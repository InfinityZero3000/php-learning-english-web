<?php

namespace App\Services\Import;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class CourseImporter extends AbstractLexiLingoImporter
{
    public function entity(): string
    {
        return 'courses';
    }

    public function import(int $limit, bool $dryRun = false, bool $reset = false, ?int $cursor = null): ImportResult
    {
        $offset = $this->startingCursor($reset, $cursor);

        [$items, $nextCursor] = $this->fetchPageSlice(
            '/api/v1/integrations/courses',
            $offset,
            $limit
        );

        $processed = 0;
        $skipped = 0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                $skipped++;

                continue;
            }

            $errors = $this->validator->validate('Course', $item);

            if ($errors !== []) {
                $skipped++;
                $this->logWarning('Skipped invalid course payload', [
                    'external_id' => $item['id'] ?? null,
                    'errors' => $errors,
                ]);

                if (! $dryRun) {
                    $this->archiveFailure($item['id'] ?? null, $item, $errors, ImportErrorCode::PayloadInvalid);
                }

                continue;
            }

            $externalId = (string) $item['id'];

            // Course detail fetch + nested write are one error boundary: a
            // provider failure or DB conflict on this course must not stop
            // the remaining courses in the page from being imported.
            try {
                $detail = $this->client->partner()
                    ->get("/api/v1/integrations/courses/{$externalId}")
                    ->throw()
                    ->json();

                $detailData = is_array($detail) ? ($detail['data'] ?? $detail) : [];
                $units = $detailData['units'] ?? [];

                DB::transaction(function () use ($item, $externalId, $units, $dryRun) {
                    $this->importCourseWithUnits($item, $externalId, $units, $dryRun);
                });
                $processed++;
            } catch (Throwable $e) {
                $skipped++;
                $errorCode = $this->classifyImportError($e);
                $this->logWarning('Course import failed, skipping this course', [
                    'external_id' => $externalId,
                    'error_code' => $errorCode->value,
                    'error' => $e->getMessage(),
                ]);

                if (! $dryRun) {
                    $this->archiveFailure($externalId, $item, [$e->getMessage()], $errorCode);
                    $this->stageItem($externalId, $item, null, 'invalid', [$e->getMessage()]);
                }
            }
        }

        if (! $dryRun) {
            $this->advanceCheckpoint($nextCursor, $reset);
        }

        $this->logInfo('Course import page complete', [
            'offset' => $offset,
            'processed' => $processed,
            'skipped' => $skipped,
            'dry_run' => $dryRun,
        ]);

        return new ImportResult($processed, $skipped, $nextCursor);
    }

    /**
     * Upsert one course plus its nested units/lessons. Runs inside the
     * caller's DB::transaction so a failure anywhere here rolls back the
     * whole course (units and lessons included), not just the failing row.
     *
     * Nested units/lessons are now validated and staged for review the same
     * way the top-level course is (issue #46) — a stageOnly run leaves the
     * whole tree unwritten and queued for admin apply; a direct run writes
     * it immediately, same as before, just with real payload validation.
     */
    private function importCourseWithUnits(array $item, string $externalId, array $units, bool $dryRun): void
    {
        $courseSlug = Str::slug($item['title']).'-'.substr(md5($externalId), 0, 8);
        $levelId = Level::query()->where('slug', $item['level'])->value('id');

        $categoryExternalId = isset($item['category_id']) ? (string) $item['category_id'] : null;
        $categoryId = $categoryExternalId
            ? CourseCategory::query()->where('source_system', 'lexilingo')->where('external_id', $categoryExternalId)->value('id')
            : null;
        $courseAttributes = [
            'level_id' => $levelId,
            'category_id' => $categoryId,
            'category_external_id' => $categoryExternalId,
            'level' => $item['level'],
            'title' => $item['title'],
            'slug' => $courseSlug,
            'description' => $item['description'] ?? null,
            'language' => $item['language'],
            'thumbnail_url' => $item['thumbnail_url'] ?? null,
            'estimated_duration' => $item['estimated_duration'] ?? null,
            'total_xp' => $item['total_xp'] ?? 0,
        ];

        if ($dryRun) {
            return;
        }

        $existingCourse = Course::query()->where('source_system', 'lexilingo')
            ->where('external_id', $externalId)->first();

        $course = null;
        if (! $this->stageOnly) {
            $course = Course::syncFromSource('course', 'lexilingo', $externalId, $courseAttributes)[0];
        }
        $this->stageChange($externalId, $item, $existingCourse, $courseAttributes);

        // Reconciliation runs whether or not the course itself was written
        // directly: a stageOnly course still has $existingCourse to
        // reconcile against when this is an update, and either way the
        // reviewer needs to see the whole tree, not just the course row.
        $this->reconcileUnits($item, $externalId, $units, $course ?? $existingCourse);
    }

    /**
     * Validate, stage and (unless stageOnly) write the unit tier of one
     * course. A unit that fails schema validation or repeats an external id
     * already seen in this course's payload is skipped entirely — archived
     * as a failure, never staged — so a malformed payload can never create
     * an orphan unit or silently reparent an existing one to the wrong
     * course. Local units the upstream payload no longer lists are staged
     * as an 'archive' proposal instead of being touched.
     */
    private function reconcileUnits(array $item, string $courseExternalId, array $units, ?Course $course): void
    {
        $seenUnitExternalIds = [];
        $seenLessonExternalIds = [];
        $incomingUnitExternalIds = [];

        foreach ($units as $unit) {
            if (! is_array($unit)) {
                continue;
            }

            $unitErrors = $this->validator->validate('Unit', $unit);
            $unitExternalId = isset($unit['id']) ? (string) $unit['id'] : null;

            if ($unitErrors === [] && $unitExternalId !== null && isset($seenUnitExternalIds[$unitExternalId])) {
                $unitErrors[] = 'Duplicate unit id within this course payload.';
            }

            $existingUnit = $unitExternalId !== null
                ? Unit::query()->where('source_system', 'lexilingo')->where('external_id', $unitExternalId)->first()
                : null;
            if ($unitErrors === [] && $existingUnit && $this->belongsToOtherCourse($existingUnit, $courseExternalId)) {
                $unitErrors[] = 'This unit already belongs to a different course.';
            }

            if ($unitErrors !== []) {
                $this->logWarning('Skipped invalid unit payload', [
                    'external_id' => $unitExternalId,
                    'course_external_id' => $courseExternalId,
                    'errors' => $unitErrors,
                ]);
                $this->archiveFailure($unitExternalId, $unit, $unitErrors, ImportErrorCode::PayloadInvalid);

                continue;
            }

            $seenUnitExternalIds[$unitExternalId] = true;
            $incomingUnitExternalIds[] = $unitExternalId;

            $unitAttributes = [
                'course_external_id' => $courseExternalId,
                'title' => $unit['title'],
                'description' => $unit['description'] ?? null,
                'sort_order' => $unit['order_index'],
                'icon_url' => $unit['icon_url'] ?? null,
                'background_color' => $unit['background_color'] ?? null,
            ];

            $unitModel = null;
            if ($course !== null && ! $this->stageOnly) {
                $unitModel = Unit::syncFromSource('unit', 'lexilingo', $unitExternalId, [
                    ...$unitAttributes,
                    'course_id' => $course->id,
                ])[0];
            }
            $this->stageChange($unitExternalId, $unit + ['course_external_id' => $courseExternalId], $existingUnit, $unitAttributes, nodeType: 'unit');

            $this->reconcileLessons(
                is_array($unit['lessons'] ?? null) ? $unit['lessons'] : [],
                $unitExternalId,
                $courseExternalId,
                $unitModel ?? $existingUnit,
                $course,
                $seenLessonExternalIds,
            );
        }

        if ($course === null) {
            // Brand new course (nothing local yet, or staged and not yet
            // applied): there is no local unit tree to reconcile removal
            // against.
            return;
        }

        foreach (Unit::query()->where('course_id', $course->id)->get() as $localUnit) {
            if (in_array($localUnit->external_id, $incomingUnitExternalIds, true)) {
                continue;
            }
            $this->proposeArchive($localUnit, 'unit', $courseExternalId);
        }
    }

    /**
     * Validate, stage and (unless stageOnly) write the lesson tier of one
     * unit. Mirrors reconcileUnits()'s guards: an invalid or duplicate
     * lesson payload is skipped and never staged, and a lesson that already
     * belongs to a different course upstream (the cross-course relation
     * this issue guards against) is rejected rather than silently
     * reparented.
     *
     * @param  array<string, true>  $seenLessonExternalIds  shared across every unit in this
     *                                                      course — a lesson id is unique per course, not per unit.
     */
    private function reconcileLessons(
        array $lessons,
        string $unitExternalId,
        string $courseExternalId,
        ?Unit $unit,
        ?Course $course,
        array &$seenLessonExternalIds,
    ): void {
        $incomingLessonExternalIds = [];

        foreach ($lessons as $lesson) {
            if (! is_array($lesson)) {
                continue;
            }

            $lessonErrors = $this->validator->validate('LessonOutline', $lesson);
            $lessonExternalId = isset($lesson['id']) ? (string) $lesson['id'] : null;

            if ($lessonErrors === [] && $lessonExternalId !== null && isset($seenLessonExternalIds[$lessonExternalId])) {
                $lessonErrors[] = 'Duplicate lesson id within this course payload.';
            }

            $existingLesson = $lessonExternalId !== null
                ? Lesson::query()->where('source_system', 'lexilingo')->where('external_id', $lessonExternalId)->first()
                : null;
            if ($lessonErrors === [] && $existingLesson && $this->belongsToOtherCourse($existingLesson, $courseExternalId)) {
                $lessonErrors[] = 'This lesson already belongs to a different course.';
            }

            if ($lessonErrors !== []) {
                $this->logWarning('Skipped invalid lesson payload', [
                    'external_id' => $lessonExternalId,
                    'unit_external_id' => $unitExternalId,
                    'course_external_id' => $courseExternalId,
                    'errors' => $lessonErrors,
                ]);
                $this->archiveFailure($lessonExternalId, $lesson, $lessonErrors, ImportErrorCode::PayloadInvalid);

                continue;
            }

            $seenLessonExternalIds[$lessonExternalId] = true;
            $incomingLessonExternalIds[] = $lessonExternalId;

            // Lesson *content* (LessonContentImporter) is a separate, still
            // direct-write sync — carry forward whatever it already wrote so
            // this structural sync never wipes it out from under it, and so
            // the fingerprint here matches exactly what gets persisted.
            $existingSnapshot = $existingLesson?->source_snapshot;
            $contentAttributes = array_intersect_key(
                is_array($existingSnapshot) ? $existingSnapshot : [],
                array_flip(['content', 'estimated_minutes', 'pass_threshold', 'exercises']),
            );
            $lessonAttributes = [
                'unit_external_id' => $unitExternalId,
                'title' => $lesson['title'],
                'slug' => Str::slug($lesson['title']).'-'.substr(md5($lessonExternalId), 0, 8),
                'sort_order' => $lesson['order_index'],
                'lesson_type' => $lesson['lesson_type'],
                'xp_reward' => $lesson['xp_reward'],
                ...$contentAttributes,
            ];

            if ($unit !== null && $course !== null && ! $this->stageOnly) {
                Lesson::syncFromSource('lesson', 'lexilingo', $lessonExternalId, [
                    ...$lessonAttributes,
                    'course_id' => $course->id,
                    'unit_id' => $unit->id,
                ]);
            }
            $this->stageChange(
                $lessonExternalId,
                $lesson + ['unit_external_id' => $unitExternalId, 'course_external_id' => $courseExternalId],
                $existingLesson,
                $lessonAttributes,
                nodeType: 'lesson',
            );
        }

        if ($unit === null) {
            return;
        }

        foreach (Lesson::query()->where('unit_id', $unit->id)->get() as $localLesson) {
            if (in_array($localLesson->external_id, $incomingLessonExternalIds, true)) {
                continue;
            }
            $this->proposeArchive($localLesson, 'lesson', $courseExternalId, $unitExternalId);
        }
    }

    /**
     * Compared by external id, not row id: when the course itself is only
     * staged (not yet written) there is no local course row to compare to.
     */
    private function belongsToOtherCourse(Model $node, string $courseExternalId): bool
    {
        return Course::query()->whereKey($node->course_id)->value('external_id') !== $courseExternalId;
    }

    /**
     * Stage a local unit/lesson the upstream payload no longer lists as an
     * 'archive' proposal — never a write. Apply (ContentOperationsController)
     * is the only place that can turn this into an actual status flip, and
     * only after re-checking ownership and learner-data guards itself.
     *
     * A locally-owned row (local_override_at) or one already archived is
     * left alone entirely: it is not this sync's to touch, and re-proposing
     * an already-archived row on every run would make "no upstream change"
     * stop being a no-op.
     *
     * $courseExternalId (and $unitExternalId, for a lesson) are carried in
     * the incoming snapshot purely so apply() can group this proposal into
     * the right course aggregate — there is no incoming payload for a
     * removal, so this is the only place that linkage can come from.
     */
    private function proposeArchive(Model $local, string $nodeType, string $courseExternalId, ?string $unitExternalId = null): void
    {
        // Only LexiLingo-owned rows are this sync's to reason about: a unit or
        // lesson an admin authored locally has no upstream counterpart to be "removed" from.
        if ($local->source_system !== 'lexilingo' || $local->local_override_at !== null || $local->status === 'archived') {
            return;
        }

        $linkage = $unitExternalId === null
            ? ['course_external_id' => $courseExternalId]
            : ['course_external_id' => $courseExternalId, 'unit_external_id' => $unitExternalId];

        // Always 'staged', regardless of this importer's stageOnly flag:
        // removing something a teacher or learner may depend on must always
        // wait for an explicit admin apply, never ride along with a direct
        // create/update write.
        $this->stageItem($local->external_id, $linkage, $local, 'archive', status: 'staged', entity: $nodeType);
    }
}
