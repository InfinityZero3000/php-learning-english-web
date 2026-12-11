<?php

namespace App\Console\Commands;

use App\Support\MongoIndexes;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use MongoDB\BSON\UTCDateTime;

/**
 * Một lần duy nhất: chép toàn bộ dữ liệu từ DB SQL cũ (connection `legacy_sql`, chỉ đọc) sang MongoDB.
 * Giữ nguyên id (id → _id số nguyên) nên mọi tham chiếu user_id/lesson_id… vẫn đúng; cập nhật bộ đếm id.
 * Chạy lại an toàn (upsert theo _id). Sau khi đối chiếu số lượng khớp thì xoá connection legacy_sql.
 */
class ImportLegacySql extends Command
{
    protected $signature = 'nosql:import-legacy-sql {--table=* : chỉ chép các bảng này}';

    protected $description = 'Chép dữ liệu từ MySQL/SQLite cũ (legacy_sql) sang MongoDB, giữ nguyên id';

    /** Bảng hạ tầng Laravel — dữ liệu tạm, không chuyển (session/cache/queue giờ ở Redis). */
    private const SKIP = ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'password_reset_tokens', 'sqlite_sequence'];

    public function handle(): int
    {
        MongoIndexes::ensure();
        $legacy = DB::connection('legacy_sql');
        $schema = Schema::connection('legacy_sql');
        $mongo = DB::connection('mongodb');
        $only = $this->option('table');
        $ok = true;

        foreach ($schema->getTables() as $info) {
            $table = $info['name'];
            if (in_array($table, self::SKIP, true) || ($only && ! in_array($table, $only, true))) {
                continue;
            }
            $columns = collect($schema->getColumns($table))->keyBy('name');
            $hasId = $columns->has('id');
            $collection = $mongo->getCollection($table);
            $maxId = 0;

            $convert = function (object $row) use ($columns, $hasId, &$maxId): array {
                $doc = [];
                foreach ((array) $row as $name => $value) {
                    $doc[$name] = $value === null ? null : $this->cast($columns[$name] ?? [], $value);
                }
                if ($hasId) {
                    $maxId = max($maxId, (int) $doc['id']);
                    $doc = ['_id' => (int) $doc['id']] + array_diff_key($doc, ['id' => 1]);
                }

                return $doc;
            };

            $write = function ($rows) use ($collection, $convert, $hasId): void {
                $docs = $rows->map($convert)->all();
                if (! $docs) {
                    return;
                }
                if (! $hasId) {
                    $collection->insertMany($docs); // bảng pivot không có id: không có khoá để upsert

                    return;
                }
                $collection->bulkWrite(array_map(
                    fn (array $d) => ['replaceOne' => [['_id' => $d['_id']], $d, ['upsert' => true]]],
                    $docs,
                ));
            };

            if ($hasId) {
                $legacy->table($table)->orderBy('id')->chunkById(500, $write);
            } else {
                $collection->deleteMany([]); // pivot không có khoá: chép lại từ đầu để chạy lại không nhân đôi
                $legacy->table($table)->orderBy($columns->keys()->first())->chunk(500, $write);
            }
            if ($hasId) {
                $mongo->getCollection('counters')->updateOne(['_id' => $table], ['$max' => ['seq' => $maxId]], ['upsert' => true]);
            }

            $sql = $legacy->table($table)->count();
            $doc = $collection->countDocuments();
            $match = $sql === $doc;
            $ok = $ok && $match;
            $this->line(sprintf('%-34s sql=%-7d mongo=%-7d %s', $table, $sql, $doc, $match ? 'OK' : 'LỆCH'));
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function sqliteLegacy(): bool
    {
        return DB::connection('legacy_sql')->getDriverName() === 'sqlite';
    }

    private function cast(array $column, mixed $value): mixed
    {
        $name = strtolower((string) ($column['type_name'] ?? ''));
        $type = strtolower((string) ($column['type'] ?? ''));

        return match (true) {
            $type === 'tinyint(1)' || $name === 'boolean' => (bool) $value,
            $name === 'json' || $name === 'jsonb' => json_decode((string) $value, true),
            // SQLite có kiểu JSON là TEXT: chỉ ở driver sqlite mới đoán JSON theo nội dung.
            $name === 'text' && $this->sqliteLegacy() && is_string($value) && in_array($value[0] ?? '', ['{', '['], true)
                && ($decoded = json_decode($value, true)) !== null => $decoded,
            in_array($name, ['datetime', 'timestamp', 'date'], true) => new UTCDateTime(Carbon::parse($value, 'UTC')->getTimestampMs()),
            in_array($name, ['int', 'integer', 'bigint', 'smallint', 'mediumint', 'tinyint'], true) => (int) $value,
            in_array($name, ['decimal', 'float', 'double', 'numeric'], true) => (float) $value,
            default => $value,
        };
    }
}
