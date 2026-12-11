<?php

namespace App\Observers;

use App\Models\LearningEvent;
use App\Services\LeaderboardService;

/** Đẩy sự kiện học vào Redis: điểm tuần khi trả lời đúng, DAU cho mọi sự kiện. */
class LearningEventObserver
{
    /** Chỉ ghi Redis sau khi transaction MongoDB commit: rollback/retry không để lại điểm "ma". */
    public bool $afterCommit = true;

    public function __construct(private readonly LeaderboardService $leaderboard) {}

    public function created(LearningEvent $event): void
    {
        $userId = $event->user_id;
        if (! $userId) {
            return;
        }

        if ($event->event_type === 'answer' && $event->is_correct === true) {
            $this->leaderboard->increment((int) $userId);
        }
        $this->leaderboard->trackActive((int) $userId);
    }
}
