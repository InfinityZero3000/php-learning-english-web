<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\OperationsAudit;
use Carbon\CarbonImmutable;
use Cassandra\Connection;
use Cassandra\Connection\StreamNodeConfig;
use Cassandra\Response\Result;

/** Cassandra is authoritative for admin preferences and read receipts. Audit rows are rebuildable. */
class AdminStore
{
    private ?Connection $client = null;

    private array $statements = [];

    private function connection(): Connection
    {
        if (! $this->client) {
            $client = new Connection([new StreamNodeConfig(
                host: config('services.cassandra.host'), port: config('services.cassandra.port'),
                username: config('services.cassandra.username'), password: config('services.cassandra.password'),
                connectTimeoutInSeconds: 2, timeoutInSeconds: 5,
            )]);
            $client->connect();
            $this->client = $client;
        }

        return $this->client;
    }

    private function run(string $cql, array $values): Result
    {
        $client = $this->connection();
        $statement = $this->statements[$cql] ??= $client->prepare($cql);

        return $client->execute($statement, [config('services.nosql.space'), ...$values]);
    }

    public function ping(): void
    {
        $this->connection()->query('SELECT release_version FROM system.local')->asRowsResult()->fetch();
    }

    public function prepare(): void
    {
        $schema = file_get_contents(base_path('scripts/nosql/cassandra/schema.cql'));
        foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
            $this->connection()->query($statement);
        }
    }

    public function preferences(int $user): array
    {
        $row = $this->run('SELECT settings FROM english_admin.preferences WHERE space=? AND user_id=?', [$user])
            ->asRowsResult()->fetch();

        return $row ? json_decode($row['settings'], true, flags: JSON_THROW_ON_ERROR)
            : ['notifications' => ['operational' => true], 'ui' => []];
    }

    public function savePreferences(int $user, array $data, bool $import = false): void
    {
        $this->run('INSERT INTO english_admin.preferences (space,user_id,settings) VALUES (?,?,?)'
            .($import ? ' IF NOT EXISTS' : ''), [$user, json_encode($data, JSON_THROW_ON_ERROR)]);
    }

    public function markRead(int $user, int $alert, bool $import = false, ?string $at = null): void
    {
        $this->run('INSERT INTO english_admin.notification_reads (space,user_id,alert_id,read_at) VALUES (?,?,?,?)'
            .($import ? ' IF NOT EXISTS' : ''), [$user, $alert, CarbonImmutable::parse($at, 'UTC')->getTimestampMs()]);
    }

    public function readIds(int $user, array $alerts): array
    {
        if (! $alerts) {
            return [];
        }
        $ids = array_values(array_unique(array_map('intval', $alerts)));
        $params = implode(',', array_fill(0, count($ids), '?'));

        return $this->run("SELECT alert_id FROM english_admin.notification_reads WHERE space=? AND user_id=? AND alert_id IN ($params)",
            [$user, ...$ids])->asRowsResult()->fetchAllColumns();
    }

    public function forget(int $user): void
    {
        foreach (['preferences', 'notification_reads'] as $table) {
            $this->run("DELETE FROM english_admin.$table WHERE space=? AND user_id=?", [$user]);
        }
    }

    /** Both logs are append-only. Replaying the same event addresses the same clustering key. */
    public function syncDaily(): int
    {
        $count = 0;
        foreach (['operations' => OperationsAudit::class, 'legacy' => AuditLog::class] as $source => $model) {
            foreach ($model::query()->cursor() as $row) {
                $time = $row->occurred_at ?? $row->created_at;
                if (! $time) {
                    continue;
                }
                $local = CarbonImmutable::instance($time)->setTimezone('Asia/Ho_Chi_Minh');
                $this->run('INSERT INTO english_admin.audit_by_day (space,day_key,occurred_at,event_key,action) VALUES (?,?,?,?,?)',
                    [$local->toDateString(), $local->getTimestampMs(), "$source-$row->id", (string) $row->action]);
                $count++;
            }
        }

        return $count;
    }

    public function daily(string $day): array
    {
        $rows = $this->run('SELECT event_key, action, toUnixTimestamp(occurred_at) AS time_ms FROM english_admin.audit_by_day WHERE space=? AND day_key=? LIMIT 50',
            [$day])->asRowsResult()->fetchAll();

        return array_map(fn ($row) => [
            'id' => $row['event_key'], 'action' => $row['action'],
            'occurred_at' => CarbonImmutable::createFromTimestampMs($row['time_ms'], 'UTC')->toISOString(),
        ], $rows);
    }

    public function removeDay(string $day): void
    {
        $this->run('DELETE FROM english_admin.audit_by_day WHERE space=? AND day_key=?', [$day]);
    }
}
