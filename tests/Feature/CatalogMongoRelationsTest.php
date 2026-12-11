<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\Vocabulary;
use App\Models\VocabularyDeck;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Quan hệ many-to-many qua collection pivot + cascade/set-null thay cho FOREIGN KEY của SQL cũ. */
class CatalogMongoRelationsTest extends TestCase
{
    public function test_pivot_relations_read_and_write_the_pivot_collection(): void
    {
        $course = Course::create(['title' => 'C', 'slug' => 'c']);
        $a = Topic::create(['name' => 'A', 'slug' => 'a']);
        $b = Topic::create(['name' => 'B', 'slug' => 'b']);

        $course->topics()->sync([$a->id, $b->id]);
        $this->assertSame(2, DB::table('course_topic')->where('course_id', $course->id)->count());
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $course->fresh()->topics->pluck('id')->all());
        $this->assertSame([$course->id], $a->courses->pluck('id')->all());

        $course->topics()->sync([$b->id]);
        $this->assertSame([$b->id], $course->fresh()->topics->pluck('id')->all());
        $this->assertSame(1, Course::query()->withCount('topics')->first()->topics_count);
        $this->assertSame([$b->id], Course::query()->with('topics')->first()->topics->pluck('id')->all());
    }

    public function test_deck_vocabularies_follow_pivot_sort_order(): void
    {
        $deck = VocabularyDeck::create(['name' => 'D', 'slug' => 'd']);
        $words = collect(['x', 'y', 'z'])->map(fn ($w) => Vocabulary::create(['word' => $w, 'meaning' => $w]));
        $deck->vocabularies()->sync([$words[2]->id => ['sort_order' => 0], $words[0]->id => ['sort_order' => 1], $words[1]->id => ['sort_order' => 2]]);

        $this->assertSame(['z', 'x', 'y'], $deck->fresh()->vocabularies->pluck('word')->all());
        $this->assertSame(['z', 'x', 'y'], VocabularyDeck::with('vocabularies')->first()->vocabularies->pluck('word')->all());
        $this->assertSame(1, $words[0]->decks()->count());
    }

    public function test_deleting_a_course_cascades_like_the_old_foreign_keys(): void
    {
        $course = Course::create(['title' => 'C', 'slug' => 'c']);
        $topic = Topic::create(['name' => 'A', 'slug' => 'a']);
        $course->topics()->attach($topic);
        $unit = Unit::create(['course_id' => $course->id, 'title' => 'U', 'sort_order' => 0]);
        $lesson = Lesson::create(['course_id' => $course->id, 'unit_id' => $unit->id, 'title' => 'L', 'slug' => 'l']);
        $other = Lesson::create(['course_id' => $course->id, 'title' => 'M', 'slug' => 'm']);
        $other->prerequisites()->attach($lesson);
        $quiz = Quiz::create(['lesson_id' => $lesson->id, 'title' => 'Q']);
        $question = Question::create(['quiz_id' => $quiz->id, 'content' => '?']);
        Answer::create(['question_id' => $question->id, 'content' => 'a']);
        $word = Vocabulary::create(['lesson_id' => $lesson->id, 'topic_id' => $topic->id, 'word' => 'w', 'meaning' => 'm']);

        $course->delete();

        foreach (['courses', 'units', 'lessons', 'quizzes', 'questions', 'answers', 'course_topic', 'lesson_prerequisites'] as $collection) {
            $this->assertSame(0, DB::table($collection)->count(), $collection);
        }
        $this->assertNull($word->fresh()->lesson_id);
        $this->assertSame($topic->id, $word->fresh()->topic_id);

        $topic->delete();
        $this->assertNull($word->fresh()->topic_id);
    }

    public function test_seeding_twice_is_idempotent_and_uses_integer_ids(): void
    {
        $this->seed();
        $counts = fn () => array_map(fn ($c) => DB::table($c)->count(), ['roles', 'levels', 'topics', 'courses', 'lessons', 'quizzes', 'questions', 'answers']);
        $first = $counts();

        $this->seed();

        $this->assertSame($first, $counts());
        $this->assertTrue(Course::query()->pluck('id')->every(fn ($id) => is_int($id)));
        $this->assertIsInt(Topic::query()->where('slug', 'food')->value('id'));
    }
}
