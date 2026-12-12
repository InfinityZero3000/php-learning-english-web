<?php

namespace App\Console\Commands;

use App\Services\AdminStore;
use App\Services\GraphSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Throwable;

class NosqlStatus extends Command
{
    protected $signature = 'nosql:status';

    protected $description = 'Kiểm tra nhanh 5 dịch vụ (MongoDB, Redis, Cassandra, Neo4j, Elasticsearch); thoát mã 1 nếu có CSDL không phản hồi';

    public function handle(GraphSyncService $graph, AdminStore $admin): int
    {
        $checks = [
            'MongoDB' => fn () => DB::connection('mongodb')->ping(),
            'Redis' => fn () => Redis::connection()->command('ping'),
            'Cassandra' => fn () => $admin->ping(),
            'Elasticsearch' => fn () => Http::timeout(3)->connectTimeout(2)
                ->get(rtrim((string) config('services.elasticsearch.host'), '/').'/_cluster/health')->throw(),
            // lessonPath() nuốt lỗi và trả null khi Neo4j không khả dụng; id 0 không tồn tại nên chỉ là phép thăm dò.
            'Neo4j' => fn () => $graph->lessonPath(0) ?? throw new \RuntimeException('Neo4j unreachable'),
        ];

        $down = 0;
        foreach ($checks as $name => $probe) {
            try {
                $probe();
                $this->line(sprintf('%-14s OK', $name));
            } catch (Throwable $e) {
                $down++;
                $this->line(sprintf('%-14s DOWN  (%s)', $name, $e->getMessage()));
            }
        }

        return $down === 0 ? self::SUCCESS : self::FAILURE;
    }
}
