<?php

namespace App\Services\Import;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\StagedItem;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Applies staged Course/Unit/Lesson items for one AdminImportRun (issue #46).
 *
 * Mirrors ContentOperationsController::apply()'s existing per-item pattern
 * for categories (lock, stale-check, syncFromSource, mark applied/stale),
 * extended to a nested tree:
 *  - parents (course) are applied before children (unit, then lesson);
 *  - one DB transaction per course aggregate, so a failure anywhere in one
 *    course's tree only rolls back that course, never a sibling course in
 *    the same apply() call;
 *  - an 'archive' proposal only ever flips `status`, and only after
 *    re-checking ownership and learner-data guards itself — never a delete.
 */
class CourseTreeApplier
{
    /**
     * @param  Collection<int, StagedItem>  $items
     * @return array{applied: list<int>, stale: list<int>, failed: list<int>, archived: list<int>, skipped: list<int>}
     */
    public function apply(Collection $items): array
    {
        $applied = $stale = $failed = $archived = $skipped = [];

        $byCourse = $items->groupBy(fn (StagedItem $item): string => $this->courseGroupKey($item));

        foreach ($byCourse as $courseItems) {
            $ordered = $courseItems->sortBy(fn (StagedItem $item): int => match ($item->entity) {
                'unit' => 1,
                'lesson' => 2,
                default => 0, // 'courses': the top-level course row
            })->values();

            $result = ['applied' => [], 'stale' => [], 'failed' => [], 'archived' => [], 'skipped' => []];

            try {
                DB::transaction(function () use ($ordered, &$result): void {
                    foreach ($ordered as $item) {
                        $this->applyItem($item, $result);
                    }
                });
                $applied = [...$applied, ...$result['applied']];
                $stale = [...$stale, ...$result['stale']];
                $failed = [...$failed, ...$result['failed']];
                $archived = [...$archived, ...$result['archived']];
                $skipped = [...$skipped, ...$result['skipped']];
            } catch (Throwable) {
                // Scoped rollback: only this course's own staged items are
                // marked failed — a sibling course in the same apply() call
                // is untouched, since each course is its own transaction.
                StagedItem::query()->whereIn('id', $ordered->pluck('id'))->update(['status' => 'failed']);
                $failed = [...$failed, ...$ordered->pluck('id')->all()];
            }
        }

        return ['applied' => $applied, 'stale' => $stale, 'failed' => $failed, 'archived' => $archived, 'skipped' => $skipped];
    }

    /**
     * The aggregate a staged item belongs to: a course's own external id for
     * every node under it (itself, its units, its units' lessons). Read from
     * incoming_snapshot rather than a dedicated column — CourseImporter
     * always carries `course_external_id` there (see stageChange() calls in
     * reconcileUnits()/reconcileLessons()/proposeArchive()), and a run page
     * is small enough (<=100 courses) that grouping in memory needs no
     * index.
     */
    private function courseGroupKey(StagedItem $item): string
    {
        if ($item->entity === 'courses') {
            return (string) $item->external_id;
        }

        return (string) (data_get($item->incoming_snapshot, 'course_external_id') ?? $item->external_id);
    }

    /**
     * @param  array{applied: list<int>, stale: list<int>, failed: list<int>, archived: list<int>, skipped: list<int>}  $result
     */
    private function applyItem(StagedItem $item, array &$result): void
    {
        $locked = StagedItem::query()->whereKey($item->id)->lockForUpdate()->first();
        if (! $locked || $locked->status !== 'staged') {
            return;
        }

        [$modelClass, $fingerprintEntity] = match ($locked->entity) {
            'unit' => [Unit::class, 'unit'],
            'lesson' => [Lesson::class, 'lesson'],
            default => [Course::class, 'course'],
        };

        /** @var Model|null $existing */
        $existing = $modelClass::query()
            ->where('source_system', 'lexilingo')
            ->where('external_id', $locked->external_id)
            ->lockForUpdate()
            ->first();

        // Same optimistic-concurrency check apply() already uses for
        // categories: a local write since staging (an edit, or an earlier
        // apply in this same request) bumps catalog_revision and/or the
        // fingerprint, so this is reported stale instead of clobbering
        // whatever changed it.
        if ((int) $existing?->catalog_revision !== (int) $locked->base_revision
            || $existing?->source_fingerprint !== $locked->base_fingerprint) {
            $locked->update(['status' => 'stale']);
            $result['stale'][] = $locked->id;

            return;
        }

        if ($locked->classification === 'archive') {
            $this->applyArchive($locked, $existing, $fingerprintEntity, $result);

            return;
        }

        $attributes = $this->attributesFor($locked, $fingerprintEntity);
        if ($attributes === null) {
            // The parent this node needs (course for a unit, unit for a
            // lesson) never actually landed in this same transaction — its
            // own staged item was stale/invalid above. Refuse to write
            // rather than create an orphan row or reparent onto nothing.
            $locked->update(['status' => 'failed']);
            $result['failed'][] = $locked->id;

            return;
        }

        [, $written] = $modelClass::syncFromSource($fingerprintEntity, 'lexilingo', $locked->external_id, $attributes);
        if (! $written) {
            $locked->update(['status' => 'stale']);
            $result['stale'][] = $locked->id;

            return;
        }
        $locked->update(['status' => 'applied']);
        $result['applied'][] = $locked->id;
    }

    /**
     * Rebuild the exact attributes CourseImporter would have written, from
     * the reviewed incoming_snapshot — never from a fresh provider fetch, so
     * apply() only ever lands what was actually reviewed. Returns null when
     * the parent this node needs has not actually landed locally.
     */
    private function attributesFor(StagedItem $locked, string $fingerprintEntity): ?array
    {
        $snapshot = $locked->incoming_snapshot ?? [];

        return match ($fingerprintEntity) {
            'course' => $this->courseAttributes($snapshot),
            'unit' => $this->unitAttributes($snapshot),
            'lesson' => $this->lessonAttributes($snapshot),
            default => null,
        };
    }

    private function courseAttributes(array $item): array
    {
        $categoryExternalId = isset($item['category_id']) ? (string) $item['category_id'] : null;

        return [
            'level_id' => Level::query()->where('slug', $item['level'] ?? null)->value('id'),
            'category_id' => $categoryExternalId
                ? CourseCategory::query()->where('source_system', 'lexilingo')->where('external_id', $categoryExternalId)->value('id')
                : null,
            'category_external_id' => $categoryExternalId,
            'level' => $item['level'] ?? null,
            'title' => $item['title'] ?? null,
            'slug' => Str::slug((string) ($item['title'] ?? '')).'-'.substr(md5((string) ($item['id'] ?? '')), 0, 8),
            'description' => $item['description'] ?? null,
            'language' => $item['language'] ?? null,
            'thumbnail_url' => $item['thumbnail_url'] ?? null,
            'estimated_duration' => $item['estimated_duration'] ?? null,
            'total_xp' => $item['total_xp'] ?? 0,
        ];
    }

    private function unitAttributes(array $unit): ?array
    {
        $courseExternalId = $unit['course_external_id'] ?? null;
        $courseId = $courseExternalId
            ? Course::query()->where('source_system', 'lexilingo')->where('external_id', $courseExternalId)->value('id')
            : null;
        if ($courseId === null) {
            return null;
        }

        return [
            'course_id' => $courseId,
            'course_external_id' => $courseExternalId,
            'title' => $unit['title'] ?? null,
            'description' => $unit['description'] ?? null,
            'sort_order' => $unit['order_index'] ?? 0,
            'icon_url' => $unit['icon_url'] ?? null,
            'background_color' => $unit['background_color'] ?? null,
        ];
    }

    private function lessonAttributes(array $lesson): ?array
    {
        $unitExternalId = $lesson['unit_external_id'] ?? null;
        $unit = $unitExternalId
            ? Unit::query()->where('source_system', 'lexilingo')->where('external_id', $unitExternalId)->first()
            : null;
        if ($unit === null) {
            return null;
        }

        // Lesson *content* (LessonContentImporter) is a separate, still
        // direct-write sync — carry forward whatever it already wrote so
        // this structural apply never wipes it out from under it. Read
        // fresh rather than from the staged snapshot: the stale-check above
        // already guarantees nothing else changed this lesson since staging.
        $existingSnapshot = Lesson::query()
            ->where('source_system', 'lexilingo')
            ->where('external_id', (string) ($lesson['id'] ?? ''))
            ->value('source_snapshot');
        $contentAttributes = array_intersect_key(
            is_array($existingSnapshot) ? $existingSnapshot : [],
            array_flip(['content', 'estimated_minutes', 'pass_threshold', 'exercises']),
        );

        return [
            'course_id' => $unit->course_id,
            'unit_id' => $unit->id,
            'unit_external_id' => $unitExternalId,
            'title' => $lesson['title'] ?? null,
            'slug' => Str::slug((string) ($lesson['title'] ?? '')).'-'.substr(md5((string) ($lesson['id'] ?? '')), 0, 8),
            'sort_order' => $lesson['order_index'] ?? 0,
            'lesson_type' => $lesson['lesson_type'] ?? null,
            'xp_reward' => $lesson['xp_reward'] ?? 0,
            ...$contentAttributes,
        ];
    }

    /**
     * @param  array{applied: list<int>, stale: list<int>, failed: list<int>, archived: list<int>, skipped: list<int>}  $result
     */
    private function applyArchive(StagedItem $locked, ?Model $existing, string $fingerprintEntity, array &$result): void
    {
        if ($existing === null || $existing->local_override_at !== null || $existing->status === 'archived') {
            // Defence in depth: CourseImporter already refuses to propose
            // archiving a locally-owned or already-archived row, but apply()
            // never trusts a staged item's classification blindly.
            $locked->update(['status' => 'skipped']);
            $result['skipped'][] = $locked->id;

            return;
        }

        if ($this->hasLearnerData($fingerprintEntity, $existing)) {
            $locked->update(['status' => 'skipped']);
            $result['skipped'][] = $locked->id;

            return;
        }

        $existing->applyLocalEdit(['status' => 'archived']);
        $locked->update(['status' => 'applied']);
        $result['archived'][] = $locked->id;
    }

    /**
     * A Unit/Lesson with any learner-facing evidence attached — progress, an
     * assignment, a learning session, or a quiz attempt — must never be
     * archived automatically: doing so would pull a lesson out from under a
     * learner mid-progress. Mirrors the dependency-count guard
     * CatalogController::deleteCourse()/LessonController::destroy() already
     * use for hard deletes, applied here to the (non-destructive) archive
     * transition instead.
     */
    private function hasLearnerData(string $fingerprintEntity, Model $existing): bool
    {
        $lessonIds = match ($fingerprintEntity) {
            'lesson' => [$existing->id],
            'unit' => DB::table('lessons')->where('unit_id', $existing->id)->pluck('id')->all(),
            default => [],
        };

        if ($lessonIds === []) {
            return false;
        }

        $quizIds = DB::table('quizzes')->whereIn('lesson_id', $lessonIds)->pluck('id');

        return DB::table('progress')->whereIn('lesson_id', $lessonIds)->exists()
            || DB::table('learning_sessions')->whereIn('lesson_id', $lessonIds)->exists()
            || DB::table('assignments')->whereIn('lesson_id', $lessonIds)->exists()
            || DB::table('attempts')->whereIn('quiz_id', $quizIds)->exists();
    }
}
