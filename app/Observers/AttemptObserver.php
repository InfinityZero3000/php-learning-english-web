<?php

namespace App\Observers;

use App\Models\Attempt;
use App\Models\User;
use App\Services\ProgressService;

/**
 * Both quiz-taking pipelines (the single-shot QuizController::submit() and the
 * step-by-step LessonQuizService used by the learner frontend) finalize their work by
 * saving an Attempt with completed_at set. Hooking Progress here, instead of in each
 * controller/service, is the one place every quiz completion — present or future — routes
 * through, so a passing attempt always counts toward its lesson regardless of which API
 * took it.
 */
class AttemptObserver
{
    public function __construct(private readonly ProgressService $progress) {}

    public function saved(Attempt $attempt): void
    {
        if ($attempt->completed_at === null || ! ($attempt->wasRecentlyCreated || $attempt->wasChanged('completed_at'))) {
            return;
        }

        $quiz = $attempt->quiz()->with('lesson')->first();
        if (! $quiz?->lesson || $attempt->score === null || $attempt->score < $quiz->passing_score) {
            return;
        }

        $user = $attempt->relationLoaded('user') ? $attempt->user : User::find($attempt->user_id);
        if (! $user) {
            return;
        }

        $this->progress->markActivityCompleted($user, $quiz->lesson, 'quiz', (int) round($attempt->score));
    }
}
