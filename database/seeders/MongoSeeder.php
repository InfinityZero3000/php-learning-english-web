<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\LearningEvent;
use App\Models\MediaListeningSession;
use App\Models\OperationsAudit;
use App\Models\User;
use App\Models\Vocabulary;
use App\Support\MongoIndexes;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use MongoDB\BSON\UTCDateTime;

/**
 * Dữ liệu mẫu cho MongoDB (demo + truy vấn báo cáo): ~5.000 learning_events trong 60 ngày,
 * 300 operations_audits, 200 audit_logs, 150 media_listening_sessions.
 * Chạy lại được: xoá document có metadata.seed=true/seeded=true rồi sinh lại.
 *   php artisan db:seed --class=MongoSeeder
 */
class MongoSeeder extends Seeder
{
    private const EVENT_TYPES = ['answer' => 70, 'pronunciation' => 10, 'vocabulary_review' => 10, 'session_started' => 5, 'session_completed' => 5];

    public function run(): void
    {
        mt_srand(20260803); // dữ liệu lặp lại được giữa các lần chạy
        MongoIndexes::ensure();

        $users = User::query()->pluck('id')->all() ?: [1];
        $vocabIds = Vocabulary::query()->limit(500)->pluck('id')->all() ?: range(1, 200);
        $actors = array_slice($users, 0, 5);

        LearningEvent::where('metadata.seed', true)->delete();
        OperationsAudit::where('context.seed', true)->delete();
        AuditLog::where('seeded', true)->delete();
        MediaListeningSession::where('seeded', true)->delete();

        $now = now('UTC');
        $weights = [];
        foreach (self::EVENT_TYPES as $type => $weight) {
            array_push($weights, ...array_fill(0, $weight, $type));
        }

        for ($chunk = 0; $chunk < 10; $chunk++) {
            $rows = [];
            for ($i = 0; $i < 500; $i++) {
                $type = $weights[array_rand($weights)];
                $isAnswer = $type === 'answer';
                $rows[] = [
                    'user_id' => $users[array_rand($users)],
                    'learning_session_id' => random_int(1, 300),
                    'event_type' => $type,
                    'request_id' => (string) Str::uuid(),
                    'is_correct' => $isAnswer ? random_int(1, 100) <= 68 : null,
                    'hint_level' => $isAnswer ? random_int(0, 3) : null,
                    'pronunciation_score' => $type === 'pronunciation' ? random_int(4000, 9900) / 100 : null,
                    'duration_ms' => random_int(800, 30000),
                    'occurred_at' => new UTCDateTime(Carbon::instance($now)->subMinutes(random_int(0, 60 * 24 * 60))->getTimestampMs()),
                    'metadata' => ['seed' => true, 'vocabulary_id' => $vocabIds[array_rand($vocabIds)], 'activity_id' => 'vocabulary:'.random_int(1, 200)],
                    'created_at' => new UTCDateTime($now->getTimestampMs()),
                    'updated_at' => new UTCDateTime($now->getTimestampMs()),
                ];
            }
            LearningEvent::insert($rows);
        }

        $actions = ['catalog.lesson.updated', 'catalog.vocabulary.created', 'user.locked', 'user.role_changed', 'quota.versioned'];
        for ($i = 0; $i < 300; $i++) {
            $action = $actions[array_rand($actions)];
            OperationsAudit::create([
                'actor_id' => $actors[array_rand($actors)],
                'action' => $action,
                'target_type' => 'App\\Models\\'.Str::studly(explode('.', $action)[1] ?? 'Lesson'),
                'target_id' => (string) random_int(1, 100),
                'request_id' => (string) Str::uuid(),
                'context' => ['seed' => true, 'ip' => '10.0.0.'.random_int(1, 254)],
                'before_state' => ['status' => 'draft'],
                'after_state' => ['status' => 'published'],
                'occurred_at' => Carbon::instance($now)->subMinutes(random_int(0, 60 * 24 * 30)),
            ]);
        }

        for ($i = 0; $i < 200; $i++) {
            $log = new AuditLog(['actor_id' => $actors[array_rand($actors)], 'actor_email' => 'admin@example.com', 'actor_role' => 'ADMIN',
                'action' => ['USER_LOCKED', 'USER_UNLOCKED', 'ROLE_CHANGED', 'PASSWORD_RESET'][random_int(0, 3)],
                'resource' => 'User #'.random_int(1, 50), 'detail' => 'seeded', 'ip' => '10.0.0.'.random_int(1, 254), 'status' => 'SUCCESS']);
            $log->forceFill(['seeded' => true])->save();
        }

        for ($i = 0; $i < 150; $i++) {
            $duration = random_int(60, 900);
            $session = new MediaListeningSession(['user_id' => $users[array_rand($users)], 'source' => 'youtube', 'external_id' => 'seed'.$i,
                'title' => 'English listening #'.$i, 'channel' => ['BBC Learning English', 'TED-Ed', 'EnglishClass101'][random_int(0, 2)],
                'duration_seconds' => $duration, 'position_seconds' => random_int(0, $duration), 'watched_percentage' => random_int(0, 100),
                'shadowing_attempts' => random_int(0, 5), 'best_pronunciation_score' => random_int(4000, 9900) / 100]);
            $session->forceFill(['seeded' => true])->save();
        }

        $this->command?->info('MongoSeeder: 5000 learning_events, 300 operations_audits, 200 audit_logs, 150 media_listening_sessions.');
    }
}
