<?php

namespace Tests\Feature\NoSql;

use App\Models\LearningEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ImportLegacySqlTest extends TestCase
{
    public function test_command_copies_legacy_rows_keeping_ids_types_and_counters_and_is_rerunnable(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'legacy').'.sqlite';
        touch($file);
        config(['database.connections.legacy_sql' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '']]);
        $schema = Schema::connection('legacy_sql');
        $schema->create('learning_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('event_type');
            $t->boolean('is_correct')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamp('occurred_at');
        });
        $schema->create('lesson_prerequisites', function (Blueprint $t) {
            $t->unsignedBigInteger('lesson_id');
            $t->unsignedBigInteger('prerequisite_lesson_id');
        });
        DB::connection('legacy_sql')->table('learning_events')->insert([
            'id' => 41, 'user_id' => 7, 'event_type' => 'answer', 'is_correct' => 1,
            'metadata' => json_encode(['vocabulary_id' => 9]), 'occurred_at' => '2026-08-01 10:00:00',
        ]);
        DB::connection('legacy_sql')->table('lesson_prerequisites')->insert(['lesson_id' => 2, 'prerequisite_lesson_id' => 1]);

        foreach ([1, 2] as $_) {
            $this->artisan('nosql:import-legacy-sql')->assertSuccessful();
        }

        $event = LearningEvent::findOrFail(41);
        $this->assertSame(41, $event->id);
        $this->assertTrue($event->is_correct);
        $this->assertSame(9, $event->metadata['vocabulary_id']);
        $this->assertSame('2026-08-01 10:00:00', $event->occurred_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(1, DB::connection('mongodb')->table('lesson_prerequisites')->count());
        $this->assertSame(1, LearningEvent::count());
        $this->assertSame(42, LearningEvent::create(['user_id' => 7, 'event_type' => 'answer', 'occurred_at' => now()])->id, 'counter continues after imported max id');
        unlink($file);
    }
}
