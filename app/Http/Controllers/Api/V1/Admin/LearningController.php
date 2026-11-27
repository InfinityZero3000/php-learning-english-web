<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use MongoDB\BSON\UTCDateTime;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LearningController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        [$from, $to, $meta] = $this->range($request);
        $this->authorizeRequest($request);
        $enrollments = DB::table('enrollments')->whereBetween('enrolled_at', [$from, $to])->count();
        $completed = DB::table('enrollments')->whereBetween('completed_at', [$from, $to])->count();
        // $avg ignores booleans in Mongo, so derive the rate from two counts (1 kept for rows imported from SQL).
        $judged = DB::table('learning_events')->whereBetween('occurred_at', [$from, $to])->whereNotNull('is_correct');
        $judgedCount = (clone $judged)->count();
        $correctRate = $judgedCount ? (clone $judged)->whereIn('is_correct', [true, 1])->count() / $judgedCount : null;

        return ApiResponse::success([
            'type' => 'learning_overview',
            'enrollments' => $enrollments,
            'completed_enrollments' => $completed,
            'completion_rate' => $enrollments ? round($completed * 100 / $enrollments, 2) : 0,
            'sessions_started' => DB::table('learning_sessions')->whereBetween('started_at', [$from, $to])->count(),
            'sessions_completed' => DB::table('learning_sessions')->whereBetween('completed_at', [$from, $to])->count(),
            'quiz_attempts' => DB::table('attempts')->whereBetween('completed_at', [$from, $to])->count(),
            'average_score' => $this->rounded(DB::table('attempts')->whereBetween('completed_at', [$from, $to])->avg('score')),
            'average_duration_ms' => $this->rounded(DB::table('learning_events')->whereBetween('occurred_at', [$from, $to])->avg('duration_ms')),
            'correct_rate' => $correctRate === null ? null : round((float) $correctRate * 100, 2),
        ], meta: $meta);
    }

    public function quizzes(Request $request): JsonResponse
    {
        [$from, $to, $meta] = $this->range($request);
        $this->authorizeRequest($request);
        // No joins on Mongo: group attempts per quiz in the database, roll the groups up to courses in PHP.
        $perQuiz = $this->aggregate('attempts', [
            ['$match' => $this->between('completed_at', $from, $to)],
            ['$group' => [
                '_id' => '$quiz_id', 'attempts' => ['$sum' => 1],
                'score_sum' => ['$sum' => '$score'],
                'score_count' => ['$sum' => ['$cond' => [['$isNumber' => '$score'], 1, 0]]],
            ]],
        ]);
        $courseOfQuiz = $this->courseOfLessons(Quiz::query()->whereIn('id', array_column($perQuiz, '_id'))->pluck('lesson_id', 'id')->all());
        $courses = [];
        foreach ($perQuiz as $row) {
            if (($courseId = $courseOfQuiz[$row['_id']] ?? null) === null) {
                continue; // inner-join semantics: attempts of a deleted quiz/lesson/course do not count
            }
            $courses[$courseId]['attempts'] = ($courses[$courseId]['attempts'] ?? 0) + $row['attempts'];
            $courses[$courseId]['score_sum'] = ($courses[$courseId]['score_sum'] ?? 0) + $row['score_sum'];
            $courses[$courseId]['score_count'] = ($courses[$courseId]['score_count'] ?? 0) + $row['score_count'];
        }
        $titles = $this->courseTitles(array_keys($courses));
        ksort($courses);
        $byCourse = [];
        foreach ($courses as $courseId => $c) {
            $byCourse[] = [
                'course_id' => $courseId, 'course_title' => $titles[$courseId], 'attempts' => (int) $c['attempts'],
                'average_score' => $c['score_count'] ? $this->rounded($c['score_sum'] / $c['score_count']) : null,
            ];
        }

        return ApiResponse::success([
            'type' => 'quiz_analytics',
            'attempts' => array_sum(array_column($byCourse, 'attempts')),
            'by_course' => $byCourse,
            'by_date' => $this->dateBuckets('attempts', 'completed_at'),
        ], meta: $meta);
    }

    public function fsrs(Request $request): JsonResponse
    {
        [$from, $to, $meta] = $this->range($request);
        $this->authorizeRequest($request);
        $reviews = DB::table('vocabulary_reviews')->whereBetween('reviewed_at', [$from, $to]);

        return ApiResponse::success([
            'type' => 'fsrs_analytics',
            'reviews' => (clone $reviews)->count(),
            'average_stability' => $this->rounded((clone $reviews)->avg('stability')),
            'average_difficulty' => $this->rounded((clone $reviews)->avg('difficulty')),
            'state_bands' => array_map(
                fn (array $row) => ['state' => $row['_id'], 'count' => (int) $row['count']],
                $this->aggregate('user_vocabularies', [
                    ['$group' => ['_id' => '$state', 'count' => ['$sum' => 1]]],
                    ['$sort' => ['_id' => 1]],
                ]),
            ),
            'by_date' => $this->dateBuckets('vocabulary_reviews', 'reviewed_at'),
        ], meta: $meta);
    }

    public function progress(Request $request): JsonResponse
    {
        [$from, $to, $meta] = $this->range($request);
        $this->authorizeRequest($request);
        $perLesson = $this->aggregate('progress', [
            ['$match' => $this->between('completed_at', $from, $to)],
            ['$group' => ['_id' => '$lesson_id', 'completed' => ['$sum' => 1]]],
        ]);
        $courseOfLesson = $this->courseOfLessons(array_fill_keys(array_column($perLesson, '_id'), null), true);
        $counts = [];
        foreach ($perLesson as $row) {
            if (($courseId = $courseOfLesson[$row['_id']] ?? null) !== null) {
                $counts[$courseId] = ($counts[$courseId] ?? 0) + $row['completed'];
            }
        }
        $titles = $this->courseTitles(array_keys($counts));
        ksort($counts);
        $byCourse = [];
        foreach ($counts as $courseId => $n) {
            $byCourse[] = ['course_id' => $courseId, 'course_title' => $titles[$courseId], 'completed_lessons' => (int) $n];
        }

        return ApiResponse::success([
            'type' => 'progress_analytics',
            'completed_lessons' => array_sum(array_column($byCourse, 'completed_lessons')),
            'by_course' => $byCourse,
            'by_date' => $this->dateBuckets('progress', 'completed_at'),
        ], meta: $meta);
    }

    public function report(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $this->authorizeRequest($request);
        $period = $from->toDateString().'/'.$to->toDateString();
        $enrollments = $this->courseCounts('enrollments', 'enrolled_at', $from, $to);
        $started = $this->courseCounts('learning_sessions', 'started_at', $from, $to);
        $completed = $this->courseCounts('enrollments', 'completed_at', $from, $to);
        $perQuiz = $this->aggregate('attempts', [
            ['$match' => $this->between('completed_at', $from, $to)],
            ['$group' => [
                '_id' => '$quiz_id', 'score_sum' => ['$sum' => '$score'],
                'score_count' => ['$sum' => ['$cond' => [['$isNumber' => '$score'], 1, 0]]],
            ]],
        ]);
        $courseOfQuiz = $this->courseOfLessons(Quiz::query()->whereIn('id', array_column($perQuiz, '_id'))->pluck('lesson_id', 'id')->all());
        $sums = [];
        foreach ($perQuiz as $row) {
            if (($courseId = $courseOfQuiz[$row['_id']] ?? null) !== null) {
                $sums[$courseId][0] = ($sums[$courseId][0] ?? 0) + $row['score_sum'];
                $sums[$courseId][1] = ($sums[$courseId][1] ?? 0) + $row['score_count'];
            }
        }
        $scores = array_map(fn (array $c) => $c[1] ? $c[0] / $c[1] : null, $sums);
        $courses = Course::query()->orderBy('id')->get(['title']);

        return response()->streamDownload(function () use ($courses, $period, $enrollments, $started, $completed, $scores): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['period', 'course_id', 'course_title', 'enrollments', 'started', 'completed', 'completion_rate', 'average_score']);
            foreach ($courses as $course) {
                $enrolled = (int) ($enrollments[$course->id] ?? 0);
                $done = (int) ($completed[$course->id] ?? 0);
                fputcsv($output, [
                    $period, $course->id, $this->safeCsv((string) $course->title), $enrolled,
                    (int) ($started[$course->id] ?? 0), $done,
                    $enrolled ? round($done * 100 / $enrolled, 2) : 0,
                    $this->rounded($scores[$course->id] ?? null),
                ]);
            }
            fclose($output);
        }, 'learning-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function range(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $to = CarbonImmutable::createFromFormat('Y-m-d', $data['to'] ?? now('UTC')->toDateString(), 'UTC')->startOfDay();
        $from = CarbonImmutable::createFromFormat('Y-m-d', $data['from'] ?? $to->subDays(29)->toDateString(), 'UTC')->startOfDay();
        if ($from->greaterThan($to) || $from->diffInDays($to) > 365) {
            throw ValidationException::withMessages(['from' => 'The inclusive date range must be between 1 and 366 days.']);
        }

        return [$from, $to->endOfDay(), ['from' => $from->toDateString(), 'to' => $to->toDateString()]];
    }

    private function authorizeRequest(Request $request): void
    {
        abort_unless($request->user()->can('manage-content'), 403);
    }

    private function dateBuckets(string $table, string $column): array
    {
        // The caller already constrains its aggregate; this helper is used only with fixed internal identifiers.
        [$from, $to] = $this->range(request());

        return array_map(fn (array $row) => ['date' => $row['_id'], 'count' => (int) $row['count']], $this->aggregate($table, [
            ['$match' => $this->between($column, $from, $to)],
            ['$group' => [
                '_id' => ['$dateToString' => ['format' => '%Y-%m-%d', 'date' => '$'.$column, 'timezone' => 'UTC']],
                'count' => ['$sum' => 1],
            ]],
            ['$sort' => ['_id' => 1]],
        ]));
    }

    /** @return array<int, int> course_id => row count */
    private function courseCounts(string $table, string $column, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return collect($this->aggregate($table, [
            ['$match' => $this->between($column, $from, $to)],
            ['$group' => ['_id' => '$course_id', 'count' => ['$sum' => 1]]],
        ]))->pluck('count', '_id')->all();
    }

    /** Run a raw aggregation; plain arrays out (no BSON objects). */
    private function aggregate(string $collection, array $pipeline): array
    {
        return DB::connection('mongodb')->getCollection($collection)
            ->aggregate($pipeline, ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']])
            ->toArray();
    }

    /** Inclusive $match on a date column (same bounds as whereBetween). */
    private function between(string $column, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [$column => ['$gte' => new UTCDateTime($from), '$lte' => new UTCDateTime($to)]];
    }

    /**
     * id => course_id for lessons. With $keysAreLessonIds the argument's keys are lesson ids;
     * otherwise it is [key => lesson_id] and the result is keyed by those keys (e.g. quiz id).
     */
    private function courseOfLessons(array $lessonIds, bool $keysAreLessonIds = false): array
    {
        $lessonOf = $keysAreLessonIds ? array_combine(array_keys($lessonIds), array_keys($lessonIds)) : $lessonIds;
        $course = Lesson::query()->whereIn('id', array_values(array_unique($lessonOf)))->pluck('course_id', 'id')->all();
        $map = [];
        foreach ($lessonOf as $key => $lessonId) {
            if (isset($course[$lessonId])) {
                $map[$key] = $course[$lessonId];
            }
        }

        return $map;
    }

    /** @return array<int, string> course_id => title, only for courses that exist */
    private function courseTitles(array $courseIds): array
    {
        return Course::query()->whereIn('id', $courseIds)->pluck('title', 'id')->all();
    }

    private function rounded(mixed $value): ?float
    {
        return $value === null ? null : round((float) $value, 2);
    }

    private function safeCsv(string $value): string
    {
        $value = preg_replace('/^[\x00-\x20\x7F]+/u', '', $value) ?? '';

        return preg_match('/^[=+\-@]/', $value) ? "'{$value}" : $value;
    }
}
