<?php

namespace Tests\Feature\NoSql;

use App\Models\LearningEvent;
use App\Models\MediaListeningSession;
use App\Models\OperationsAudit;
use Database\Seeders\MongoSeeder;
use Tests\TestCase;

class MongoSeederTest extends TestCase
{
    public function test_seeder_fills_collections_and_is_rerunnable(): void
    {
        $this->seed(MongoSeeder::class);
        $this->seed(MongoSeeder::class);

        $this->assertSame(5000, LearningEvent::count());
        $this->assertSame(300, OperationsAudit::count());
        $this->assertSame(150, MediaListeningSession::count());
        $this->assertGreaterThan(0, LearningEvent::where('event_type', 'answer')->where('is_correct', true)->count());
    }
}
