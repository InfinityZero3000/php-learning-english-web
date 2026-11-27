<?php

namespace App\Console\Commands;

use App\Services\VocabularySearchService;
use Illuminate\Console\Command;
use Throwable;

class IndexSearch extends Command
{
    protected $signature = 'nosql:index-search {--fresh : Xoá index cũ rồi tạo lại}';

    protected $description = 'Tạo index Elasticsearch `vocabularies` và index toàn bộ từ vựng';

    public function handle(VocabularySearchService $search): int
    {
        try {
            $search->ensureIndex((bool) $this->option('fresh'));
            $count = $search->indexAll();
        } catch (Throwable $e) {
            $this->error('Elasticsearch indexing failed: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info("Indexed {$count} vocabulary documents.");

        return self::SUCCESS;
    }
}
