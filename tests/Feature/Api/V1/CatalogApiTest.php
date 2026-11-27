<?php

namespace Tests\Feature\Api\V1;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\Quiz;
use App\Models\Topic;
use App\Models\Unit;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LessonQuizSeeder;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    private int $course1Id;

    private int $course2Id;

    private int $lesson1Id;

    private int $beginnerLevelId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
        $this->seed(LessonQuizSeeder::class);

        $this->course1Id = Course::where('slug', 'tieng-anh-co-ban')->value('id');
        $this->course2Id = Course::where('slug', 'tieng-anh-giao-tiep')->value('id');
        $this->lesson1Id = Lesson::where('slug', 'dong-vat-hoang-da')->value('id');
        $this->beginnerLevelId = Level::where('slug', 'beginner')->value('id');
    }

    public function test_courses_listing_returns_paginated_published_courses(): void
    {
        $this->getJson('/api/v1/catalog/courses')
            ->assertOk()
            ->assertJsonStructure([
                'data',
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 2);
    }

    public function test_courses_can_be_searched(): void
    {
        $this->getJson('/api/v1/catalog/courses?search=Cơ+Bản')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'tieng-anh-co-ban');
    }

    public function test_courses_can_be_filtered_by_level(): void
    {
        $this->getJson("/api/v1/catalog/courses?level_id={$this->beginnerLevelId}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'tieng-anh-co-ban');
    }

    public function test_course_detail_returns_course_data(): void
    {
        $this->getJson("/api/v1/catalog/courses/{$this->course1Id}")
            ->assertOk()
            ->assertJsonPath('data.slug', 'tieng-anh-co-ban')
            ->assertJsonStructure(['data' => ['id', 'title', 'slug', 'lessons_count']])
            // Course has 3 lessons total but one ('mau-sac') is still draft; the
            // count shown to learners must match what they can actually open.
            ->assertJsonPath('data.lessons_count', 2);

        $this->getJson('/api/v1/catalog/courses?search=Cơ+Bản')
            ->assertOk()
            ->assertJsonPath('data.0.lessons_count', 2);
    }

    public function test_lessons_listing_returns_published_lessons(): void
    {
        $this->getJson('/api/v1/catalog/lessons')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta'])
            ->assertJsonPath('meta.total', 2);
    }

    public function test_draft_lessons_are_not_listed(): void
    {
        $this->getJson('/api/v1/catalog/lessons')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $response = $this->getJson('/api/v1/catalog/lessons');
        $slugs = collect($response->json('data'))->pluck('slug')->toArray();
        $this->assertNotContains('mau-sac', $slugs);
    }

    public function test_course_lessons_returns_paginated_result(): void
    {
        $this->getJson("/api/v1/catalog/courses/{$this->course1Id}/lessons")
            ->assertOk()
            ->assertJsonStructure(['data', 'meta'])
            ->assertJsonPath('meta.total', 2);
    }

    public function test_lesson_detail_returns_lesson_with_content(): void
    {
        $this->getJson("/api/v1/catalog/lessons/{$this->lesson1Id}")
            ->assertOk()
            ->assertJsonPath('data.slug', 'dong-vat-hoang-da')
            ->assertJsonStructure(['data' => ['quizzes_count', 'vocabularies_count']]);
    }

    public function test_pagination_respects_per_page(): void
    {
        $this->getJson('/api/v1/catalog/lessons?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(1, 'data');
    }

    public function test_topics_are_public_and_ordered_for_vocabulary_filters(): void
    {
        Topic::create(['name' => 'Zebra', 'slug' => 'zebra']);
        Topic::create(['name' => 'Aardvark', 'slug' => 'aardvark']);

        $this->getJson('/api/v1/catalog/topics')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'slug']], 'meta'])
            ->assertJsonPath('data.0.name', 'Aardvark');
    }

    public function test_unpublished_content_is_hidden_from_public_catalog(): void
    {
        $lesson = Lesson::findOrFail($this->lesson1Id);
        $course = $lesson->course;
        Quiz::query()->where('lesson_id', $lesson->id)->update(['status' => 'draft']);

        $this->getJson("/api/v1/catalog/lessons/{$lesson->id}")
            ->assertOk()
            ->assertJsonPath('data.quizzes', [])
            ->assertJsonPath('data.quizzes_count', 0);

        // The lesson list's quiz badge must match the detail page, not count drafts too.
        $listed = collect($this->getJson('/api/v1/catalog/lessons?per_page=100')->json('data'))
            ->firstWhere('id', $lesson->id);
        $this->assertSame(0, $listed['quizzes_count']);

        $unit = Unit::create(['course_id' => $course->id, 'title' => 'Draft unit', 'status' => 'draft']);
        $lesson->update(['unit_id' => $unit->id]);
        $this->getJson("/api/v1/catalog/lessons/{$lesson->id}")->assertNotFound();
        $this->assertNotContains($lesson->id, collect($this->getJson('/api/v1/catalog/lessons?per_page=100')->json('data'))->pluck('id'));

        $lesson->update(['unit_id' => null]);
        $course->update(['status' => 'draft']);
        $this->getJson("/api/v1/catalog/courses/{$course->id}")->assertNotFound();
        $this->getJson("/api/v1/catalog/courses/{$course->id}/lessons")->assertNotFound();
        $this->getJson("/api/v1/catalog/lessons/{$lesson->id}")->assertNotFound();
        $this->assertNotContains($lesson->id, collect($this->getJson('/api/v1/catalog/lessons?per_page=100')->json('data'))->pluck('id'));
    }
}
