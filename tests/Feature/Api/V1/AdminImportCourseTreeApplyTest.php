<?php

namespace Tests\Feature\Api\V1;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Progress;
use App\Models\Role;
use App\Models\StagedItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Issue #46: a staged Course -> Unit -> Lesson import is reviewed before it
 * lands, upstream removals are archive *proposals* (never deletes), and
 * learner history / local ownership always wins.
 */
class AdminImportCourseTreeApplyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config()->set('features.lexilingo_import', true);
        config()->set('features.lexilingo_import_apply', true);
        config()->set('services.lexilingo.backend_url', 'http://localhost');
        config()->set('services.lexilingo.partner_api_key', 'partner-test');
    }

    public function test_staged_import_writes_nothing_and_lists_course_unit_and_lesson_for_review(): void
    {
        $run = $this->importCourse([$this->unit('u1', 1, [$this->lesson('l1', 1), $this->lesson('l2', 2)])]);

        $this->assertDatabaseMissing('courses', ['external_id' => 'c1']);
        $this->assertDatabaseMissing('units', ['external_id' => 'u1']);
        foreach ([['courses', 'c1'], ['unit', 'u1'], ['lesson', 'l1'], ['lesson', 'l2']] as [$entity, $id]) {
            $this->assertDatabaseHas('staged_items', [
                'admin_import_run_id' => $run, 'entity' => $entity, 'external_id' => $id,
                'classification' => 'new', 'status' => 'staged',
            ]);
        }
    }

    public function test_apply_lands_parents_before_children_and_a_rerun_is_a_no_op(): void
    {
        $units = [$this->unit('u1', 1, [$this->lesson('l1', 1)])];
        $run = $this->importCourse($units);

        $this->apply($run)->assertOk()->assertJsonCount(3, 'data.applied');

        $course = Course::where('external_id', 'c1')->firstOrFail();
        $unit = Unit::where('external_id', 'u1')->firstOrFail();
        $lesson = Lesson::where('external_id', 'l1')->firstOrFail();
        $this->assertSame($course->id, $unit->course_id);
        $this->assertSame($unit->id, $lesson->unit_id);
        $this->assertSame($course->id, $lesson->course_id);

        // Same payload again: every node is 'unchanged', so there is nothing to apply.
        $rerun = $this->importCourse($units);
        $this->assertSame(3, StagedItem::where('admin_import_run_id', $rerun)->where('classification', 'unchanged')->count());
        $this->assertSame(0, StagedItem::where('admin_import_run_id', $rerun)->whereIn('classification', ['new', 'update', 'archive'])->count());
        $this->apply($rerun)->assertOk()->assertJsonPath('data.applied', []);
        $this->assertSame(1, Unit::where('external_id', 'u1')->count());
        $this->assertSame(1, Lesson::where('external_id', 'l1')->count());
    }

    public function test_upstream_removal_is_proposed_for_review_and_archived_without_deleting(): void
    {
        $this->apply($this->importCourse([$this->unit('u1', 1, [$this->lesson('l1', 1), $this->lesson('l2', 2)])]));

        $run = $this->importCourse([$this->unit('u1', 1, [$this->lesson('l1', 1)])]);

        // Visible in the review diff before anything is applied.
        $this->assertDatabaseHas('staged_items', [
            'admin_import_run_id' => $run, 'entity' => 'lesson', 'external_id' => 'l2',
            'classification' => 'archive', 'status' => 'staged',
        ]);
        $this->assertNotSame('archived', Lesson::where('external_id', 'l2')->value('status'), 'Proposing must not touch the lesson.');

        $this->apply($run)->assertOk()->assertJsonCount(1, 'data.archived');

        $lesson = Lesson::where('external_id', 'l2')->firstOrFail();
        $this->assertSame('archived', $lesson->status);
        $this->assertSame(1, Lesson::where('external_id', 'l1')->count());
    }

    public function test_archive_is_skipped_for_a_lesson_with_learner_progress(): void
    {
        $this->apply($this->importCourse([$this->unit('u1', 1, [$this->lesson('l1', 1), $this->lesson('l2', 2)])]));
        $lesson = Lesson::where('external_id', 'l2')->firstOrFail();
        Progress::create(['user_id' => $this->user('learner')->id, 'lesson_id' => $lesson->id, 'status' => 'in_progress']);

        $run = $this->importCourse([$this->unit('u1', 1, [$this->lesson('l1', 1)])]);
        $this->apply($run)->assertOk()->assertJsonCount(1, 'data.skipped')->assertJsonPath('data.archived', []);

        $this->assertNotSame('archived', $lesson->fresh()->status);
        $this->assertDatabaseHas('staged_items', ['external_id' => 'l2', 'classification' => 'archive', 'status' => 'skipped']);
    }

    public function test_locally_owned_and_locally_authored_nodes_are_never_proposed_for_archive(): void
    {
        $this->apply($this->importCourse([$this->unit('u1', 1, [$this->lesson('l1', 1), $this->lesson('l2', 2)])]));
        $unit = Unit::where('external_id', 'u1')->firstOrFail();
        // An admin edited l2 locally, and authored a brand-new lesson in the same unit.
        Lesson::where('external_id', 'l2')->firstOrFail()->applyLocalEdit(['title' => 'Edited locally']);
        Lesson::create([
            'course_id' => $unit->course_id, 'unit_id' => $unit->id, 'title' => 'Local only',
            'slug' => 'local-only', 'sort_order' => 9, 'status' => 'published',
        ]);

        $run = $this->importCourse([$this->unit('u1', 1, [$this->lesson('l1', 1)])]);

        $this->assertDatabaseMissing('staged_items', ['admin_import_run_id' => $run, 'classification' => 'archive']);
    }

    public function test_malformed_nodes_are_skipped_and_never_create_orphans_or_cross_course_links(): void
    {
        // Another course already owns lesson l9.
        $other = Course::create(['source_system' => 'lexilingo', 'external_id' => 'c-other', 'title' => 'Other', 'slug' => 'other', 'language' => 'en']);
        $otherUnit = Unit::create(['course_id' => $other->id, 'source_system' => 'lexilingo', 'external_id' => 'u-other', 'title' => 'U', 'sort_order' => 1]);
        Lesson::create(['course_id' => $other->id, 'unit_id' => $otherUnit->id, 'source_system' => 'lexilingo', 'external_id' => 'l9', 'title' => 'L', 'slug' => 'l9', 'sort_order' => 1]);

        $run = $this->importCourse([
            $this->unit('u1', 1, [$this->lesson('l1', 1), $this->lesson('l9', 2)]),
            $this->unit('u1', 2, [$this->lesson('l3', 1)]),                      // duplicate unit id
            ['id' => 'u-bad', 'title' => 'No order', 'lessons' => []],           // fails schema
        ]);

        $staged = fn (string $entity, string $id) => StagedItem::where('admin_import_run_id', $run)
            ->where('entity', $entity)->where('external_id', $id)->exists();
        $this->assertTrue($staged('unit', 'u1'));
        $this->assertTrue($staged('lesson', 'l1'));
        $this->assertFalse($staged('lesson', 'l9'), 'A lesson owned by another course must not be staged.');
        $this->assertFalse($staged('lesson', 'l3'), 'Children of a duplicate unit must not be staged.');
        $this->assertFalse($staged('unit', 'u-bad'));
    }

    public function test_one_failing_course_rolls_back_only_its_own_aggregate(): void
    {
        // c2's two units share order_index=1, violating units.(course_id, sort_order) at apply time.
        $run = $this->importCourses([
            $this->course('c1', [$this->unit('u1', 1, [$this->lesson('l1', 1)])]),
            $this->course('c2', [$this->unit('u2a', 1, [$this->lesson('l2', 1)]), $this->unit('u2b', 1, [])]),
        ]);

        $response = $this->apply($run)->assertOk();

        $this->assertNotEmpty($response->json('data.failed'), 'c2 items are reported failed');
        $this->assertDatabaseHas('courses', ['external_id' => 'c1']);
        $this->assertDatabaseHas('lessons', ['external_id' => 'l1']);
        $this->assertDatabaseMissing('courses', ['external_id' => 'c2']);
        $this->assertDatabaseMissing('units', ['external_id' => 'u2a']);
        $this->assertDatabaseMissing('lessons', ['external_id' => 'l2']);
    }

    // ---- helpers -------------------------------------------------------

    private function course(string $id, array $units): array
    {
        return ['id' => $id, 'units' => $units];
    }

    private function unit(string $id, int $order, array $lessons): array
    {
        return [
            'id' => $id, 'title' => "Unit {$id}", 'description' => null, 'order_index' => $order,
            'background_color' => null, 'icon_url' => null, 'lessons' => $lessons,
        ];
    }

    private function lesson(string $id, int $order): array
    {
        return ['id' => $id, 'title' => "Lesson {$id}", 'order_index' => $order, 'lesson_type' => 'vocabulary', 'xp_reward' => 10];
    }

    private function importCourse(array $units): int
    {
        return $this->importCourses([$this->course('c1', $units)]);
    }

    /** @param list<array{id: string, units: array}> $courses */
    private function importCourses(array $courses): int
    {
        $fakes = ['http://localhost/api/v1/integrations/courses*' => Http::response(array_map(fn (array $c): array => [
            'id' => $c['id'], 'title' => "Course {$c['id']}", 'description' => null, 'language' => 'en',
            'level' => 'beginner', 'tags' => [], 'thumbnail_url' => null,
            'total_lessons' => 0, 'total_xp' => 0, 'estimated_duration' => 30,
        ], $courses))];
        foreach (array_reverse($courses) as $c) {
            $fakes = ["http://localhost/api/v1/integrations/courses/{$c['id']}" => Http::response(['data' => ['id' => $c['id'], 'units' => $c['units']]])] + $fakes;
        }
        Http::swap(new Factory); // a second fake() would never override the first
        Http::fake($fakes);

        // The reset endpoint always re-reads from offset 0: a plain start would resume from the
        // checkpoint an earlier apply advanced, and see an empty page.
        $response = $this->actingAs($this->user('super_admin'))->withHeader('X-Request-ID', (string) Str::uuid())
            ->postJson('/api/v1/admin/imports/reset', ['entity' => 'courses', 'limit' => 50])
            ->assertStatus(202);

        return (int) $response->json('data.id');
    }

    private function apply(int $run): TestResponse
    {
        return $this->actingAs($this->user('super_admin'))->withHeader('X-Request-ID', (string) Str::uuid())
            ->postJson("/api/v1/admin/imports/runs/{$run}/apply", []);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->value('id')]);
    }
}
