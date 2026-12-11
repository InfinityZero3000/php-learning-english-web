<?php

namespace Tests\Feature\NoSql;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vocabulary;
use App\Services\GraphSyncService;
use Illuminate\Support\Facades\DB;
use Laudis\Neo4j\Contracts\ClientInterface;
use Laudis\Neo4j\Contracts\TransactionInterface;
use Laudis\Neo4j\Databags\SummarizedResult;
use Laudis\Neo4j\Types\CypherMap;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class GraphSyncTest extends TestCase
{
    /** @param list<array<string,mixed>> $rows */
    private function cypherResult(array $rows = []): SummarizedResult
    {
        $summary = null;

        return new SummarizedResult($summary, array_map(fn ($r) => new CypherMap($r), $rows));
    }

    private function catalog(): array
    {
        $course = Course::create(['title' => 'English', 'slug' => 'english', 'status' => 'published', 'language' => 'en']);
        $unit = Unit::create(['course_id' => $course->id, 'title' => 'U1', 'sort_order' => 1, 'status' => 'published']);
        $l1 = Lesson::create(['course_id' => $course->id, 'unit_id' => $unit->id, 'title' => 'L1', 'slug' => 'l1', 'sort_order' => 1, 'status' => 'published']);
        $l2 = Lesson::create(['course_id' => $course->id, 'unit_id' => $unit->id, 'title' => 'L2', 'slug' => 'l2', 'sort_order' => 2, 'status' => 'published']);
        $l3 = Lesson::create(['course_id' => $course->id, 'title' => 'L3 no unit', 'slug' => 'l3', 'sort_order' => 3, 'status' => 'draft']);
        DB::table('lesson_prerequisites')->insert(['lesson_id' => $l2->id, 'prerequisite_lesson_id' => $l1->id]);
        $topic = Topic::create(['name' => 'Food', 'slug' => 'food']);
        Vocabulary::create(['lesson_id' => $l1->id, 'topic_id' => $topic->id, 'word' => 'apple', 'meaning' => 'quả táo']);

        return [$l1, $l2, $l3];
    }

    public function test_sync_creates_constraints_and_rebuilds_in_one_transaction(): void
    {
        $this->catalog();
        $calls = [];
        $record = function (string $cypher, iterable $params = []) use (&$calls) {
            $calls[] = [$cypher, $params];

            return $this->cypherResult();
        };
        $tx = $this->mock(TransactionInterface::class, fn (MockInterface $m) => $m->shouldReceive('run')->andReturnUsing($record));
        $client = $this->mock(ClientInterface::class, function (MockInterface $m) use ($record, $tx): void {
            $m->shouldReceive('run')->andReturnUsing($record);
            $m->shouldReceive('writeTransaction')->once()->andReturnUsing(fn (callable $handler) => $handler($tx));
        });

        $counts = (new GraphSyncService($client))->sync();

        $this->assertSame(['courses' => 1, 'topics' => 1, 'units' => 1, 'lessons' => 3, 'vocabulary' => 1, 'prerequisites' => 1], $counts);
        $cypher = array_column($calls, 0);
        $this->assertCount(5, array_filter($cypher, fn ($c) => str_starts_with($c, 'CREATE CONSTRAINT') && str_contains($c, 'IF NOT EXISTS')));
        foreach ([GraphSyncService::MERGE_COURSES, GraphSyncService::MERGE_UNITS, GraphSyncService::LINK_LESSON_UNIT,
            GraphSyncService::LINK_LESSON_COURSE, GraphSyncService::MERGE_PREREQUISITES, GraphSyncService::LINK_VOCAB_LESSON,
            GraphSyncService::LINK_VOCAB_TOPIC] as $statement) {
            $this->assertContains($statement, $cypher);
        }
        $this->assertStringContainsString('MERGE', GraphSyncService::MERGE_LESSONS);
        // Dựng lại: xoá catalog cũ trước mọi MERGE (cùng transaction), nên node đã xoá ở MongoDB không còn trong đồ thị.
        $this->assertSame(5, array_search(GraphSyncService::CLEAR_CATALOG, $cypher, true));
        $prereq = collect($calls)->firstWhere(0, GraphSyncService::MERGE_PREREQUISITES);
        $this->assertCount(1, $prereq[1]['rows']);
    }

    public function test_lesson_path_maps_rows_and_degrades_when_neo4j_is_down(): void
    {
        $client = $this->mock(ClientInterface::class, function (MockInterface $m): void {
            $m->shouldReceive('run')->with(GraphSyncService::PREREQUISITE_CHAIN, ['id' => 9])
                ->andReturn($this->cypherResult([['id' => 3, 'title' => 'Base', 'depth' => 2]]));
            $m->shouldReceive('run')->with(GraphSyncService::RELATED_VOCABULARY, ['id' => 9])
                ->andReturn($this->cypherResult([['id' => 11, 'word' => 'pear', 'topic' => 'Food']]));
        });
        $path = (new GraphSyncService($client))->lessonPath(9);
        $this->assertSame([['id' => 3, 'title' => 'Base', 'depth' => 2]], $path['prerequisites']);
        $this->assertSame([['id' => 11, 'word' => 'pear', 'topic' => 'Food']], $path['related_vocabulary']);

        $down = $this->mock(ClientInterface::class, fn (MockInterface $m) => $m->shouldReceive('run')->andThrow(new RuntimeException('bolt down')));
        $this->assertNull((new GraphSyncService($down))->lessonPath(9));
    }

    public function test_path_endpoint_auth_visibility_and_shape(): void
    {
        [$l1, $l2, $l3] = $this->catalog();
        $this->getJson("/api/v1/lessons/{$l2->id}/path")->assertUnauthorized();

        $this->mock(GraphSyncService::class, function (MockInterface $m) use ($l1, $l2, $l3): void {
            $m->shouldReceive('lessonPath')->once()->with($l2->id)->andReturn([
                'prerequisites' => [['id' => $l1->id, 'title' => 'L1', 'depth' => 1], ['id' => $l3->id, 'title' => 'draft', 'depth' => 1]],
                'related_vocabulary' => [],
            ]);
        });
        $user = User::factory()->create();
        $this->actingAs($user)->getJson("/api/v1/lessons/{$l2->id}/path")
            ->assertOk()
            ->assertJsonPath('meta.source', 'neo4j')
            ->assertJsonCount(1, 'data.prerequisites')
            ->assertJsonPath('data.prerequisites.0.id', $l1->id);

        // Bài draft không hiển thị cho learner -> 404, không gọi Neo4j.
        $this->actingAs($user)->getJson("/api/v1/lessons/{$l3->id}/path")->assertNotFound();
    }

    public function test_path_endpoint_hides_related_vocabulary_of_unpublished_lessons(): void
    {
        [$l1, $l2, $l3] = $this->catalog();
        $shown = Vocabulary::create(['lesson_id' => $l1->id, 'word' => 'pear', 'meaning' => 'lê']);
        $loose = Vocabulary::create(['word' => 'plum', 'meaning' => 'mận']);
        $hidden = Vocabulary::create(['lesson_id' => $l3->id, 'word' => 'secret', 'meaning' => 'bí mật']);
        $this->mock(GraphSyncService::class, fn (MockInterface $m) => $m->shouldReceive('lessonPath')->andReturn([
            'prerequisites' => [],
            'related_vocabulary' => array_map(fn ($v) => ['id' => $v->id, 'word' => $v->word, 'topic' => null], [$shown, $loose, $hidden]),
        ]));

        $this->actingAs(User::factory()->create())->getJson("/api/v1/lessons/{$l2->id}/path")
            ->assertOk()->assertJsonCount(2, 'data.related_vocabulary')
            ->assertJsonPath('data.related_vocabulary.0.word', 'pear')
            ->assertJsonPath('data.related_vocabulary.1.word', 'plum');
    }

    public function test_path_endpoint_degrades_to_empty_when_graph_is_unavailable(): void
    {
        [, $l2] = $this->catalog();
        $this->mock(GraphSyncService::class, fn (MockInterface $m) => $m->shouldReceive('lessonPath')->andReturn(null));

        $this->actingAs(User::factory()->create())->getJson("/api/v1/lessons/{$l2->id}/path")
            ->assertOk()->assertJsonPath('meta.source', 'unavailable')->assertJsonPath('data.prerequisites', []);
    }
}
