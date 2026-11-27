<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\Progress;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProgressService
{
    /**
     * Record that the learner finished one activity type ("vocabulary" or "quiz") for a
     * lesson. The lesson only reaches full completion once every activity type the lesson
     * actually has (vocabulary cards, a published quiz) has been recorded — a lesson with
     * no vocabulary never blocks on vocabulary, and one with no quiz never blocks on a quiz.
     */
    public function markActivityCompleted(User $user, Lesson $lesson, string $activity, ?int $score = null): Progress
    {
        $column = match ($activity) {
            'vocabulary' => 'vocabulary_completed_at',
            'quiz' => 'quiz_completed_at',
            default => throw new \InvalidArgumentException("Unknown progress activity [{$activity}]."),
        };

        return DB::transaction(function () use ($user, $lesson, $column, $score): Progress {
            $progress = Progress::query()
                ->where('user_id', $user->id)
                ->where('lesson_id', $lesson->id)
                ->lockForUpdate()
                ->first() ?? Progress::create([
                    'user_id' => $user->id,
                    'lesson_id' => $lesson->id,
                    'status' => 'in_progress',
                    'started_at' => now(),
                ]);

            if ($progress->{$column} === null) {
                $progress->{$column} = now();
            }
            if ($score !== null) {
                $progress->best_score = max($progress->best_score ?? 0, $score);
            }
            if ($progress->completed_at === null && $this->satisfiesCompletion($lesson, $progress)) {
                $progress->completed_at = now();
                $progress->status = 'completed';
            } elseif ($progress->status !== 'completed') {
                $progress->status = 'in_progress';
            }
            $progress->save();

            return $progress;
        });
    }

    private function satisfiesCompletion(Lesson $lesson, Progress $progress): bool
    {
        $needsVocabulary = $lesson->vocabularies()->exists();
        $needsQuiz = $lesson->quizzes()->where('status', 'published')->exists();

        return (! $needsVocabulary || $progress->vocabulary_completed_at !== null)
            && (! $needsQuiz || $progress->quiz_completed_at !== null);
    }
}
