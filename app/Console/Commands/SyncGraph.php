<?php

namespace App\Console\Commands;

use App\Services\GraphSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncGraph extends Command
{
    protected $signature = 'nosql:sync-graph';

    protected $description = 'Đồng bộ catalog (course/unit/lesson/vocabulary/topic) từ MongoDB sang đồ thị Neo4j';

    public function handle(GraphSyncService $graph): int
    {
        try {
            $counts = $graph->sync();
        } catch (Throwable $e) {
            $this->error('Neo4j sync failed: '.$e->getMessage());

            return self::FAILURE;
        }

        foreach ($counts as $label => $n) {
            $this->line(sprintf('%-14s %d', $label, $n));
        }

        return self::SUCCESS;
    }
}
