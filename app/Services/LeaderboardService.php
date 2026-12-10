<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Bảng xếp hạng tuần (Redis ZSET) + đếm người học hoạt động mỗi ngày (HyperLogLog).
 * Mọi lệnh Redis đều bọc try/catch: Redis sập chỉ ghi warning, không làm hỏng request.
 */
class LeaderboardService
{
    private const TTL_SECONDS = 14 * 86400;

    public function weekKey(?\DateTimeInterface $at = null): string
    {
        return 'leaderboard:'.($at ?? now())->format('o-\WW'); // vd leaderboard:2026-W48
    }

    public function dauKey(?\DateTimeInterface $at = null): string
    {
        return 'dau:'.($at ?? now())->format('Y-m-d');
    }

    /** +1 điểm cho user ở bảng tuần hiện tại (gọi khi trả lời đúng). */
    public function increment(int $userId): void
    {
        $this->safe(function () use ($userId): void {
            $key = $this->weekKey();
            Redis::zincrby($key, 1, (string) $userId);
            Redis::expire($key, self::TTL_SECONDS);
        }, null);
    }

    /** Ghi nhận user hoạt động hôm nay (HyperLogLog, xấp xỉ ~0.81% sai số). */
    public function trackActive(int $userId): void
    {
        $this->safe(function () use ($userId): void {
            $key = $this->dauKey();
            Redis::pfadd($key, [(string) $userId]);
            Redis::expire($key, self::TTL_SECONDS);
        }, null);
    }

    public function dailyActiveUsers(?\DateTimeInterface $at = null): int
    {
        return (int) $this->safe(fn () => Redis::pfcount($this->dauKey($at)), 0);
    }

    /** @return list<array{rank:int,user_id:int,name:?string,score:int}> */
    public function top(int $limit = 10, ?\DateTimeInterface $at = null): array
    {
        $scores = $this->safe(
            fn () => Redis::zrevrange($this->weekKey($at), 0, max(1, $limit) - 1, ['withscores' => true]),
            [],
        );
        if (! is_array($scores) || $scores === []) {
            return [];
        }

        // Một query duy nhất cho tên của cả top N.
        $names = User::query()->whereIn('id', array_map('intval', array_keys($scores)))->pluck('name', 'id');
        $rows = [];
        $rank = 0;
        foreach ($scores as $userId => $score) {
            $rows[] = [
                'rank' => ++$rank,
                'user_id' => (int) $userId,
                'name' => $names[(int) $userId] ?? null,
                'score' => (int) $score,
            ];
        }

        return $rows;
    }

    /** Gỡ user khỏi các bảng tuần còn sống (tuần này + tuần trước, TTL 14 ngày) — dùng khi xoá/ẩn danh tài khoản. */
    /** Xoá bảng xếp hạng tuần hiện tại (seeder chạy lại không cộng dồn điểm). */
    public function resetWeek(): void
    {
        $this->safe(fn () => Redis::del($this->weekKey()), null);
    }

    public function forget(int $userId): void
    {
        $this->safe(function () use ($userId): void {
            foreach ([now(), now()->subWeek()] as $at) {
                Redis::zrem($this->weekKey($at), (string) $userId);
            }
        }, null);
    }

    private function safe(callable $fn, mixed $fallback): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            Log::warning('Redis unavailable: '.$e->getMessage());

            return $fallback;
        }
    }
}
