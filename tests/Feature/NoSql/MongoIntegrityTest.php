<?php

namespace Tests\Feature\NoSql;

use App\Exceptions\DeleteRestrictedException;
use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LearningEvent;
use App\Models\Lesson;
use App\Models\OperationsAudit;
use App\Models\Progress;
use App\Models\Quiz;
use App\Models\SupervisionAlert;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Các ràng buộc mà schema SQL cũ có sẵn (FOR UPDATE, FK, UNIQUE) và nay do code + index MongoDB đảm nhận. */
class MongoIntegrityTest extends TestCase
{
    public function test_lock_for_update_conflicts_with_a_concurrent_writer_and_retries_on_fresh_data(): void
    {
        $user = User::factory()->create(['name' => 'before']);
        $mongo = DB::connection('mongodb');
        $other = $mongo->getClient()->startSession();
        $other->startTransaction();
        $mongo->getCollection('users')->updateOne(['_id' => $user->id], ['$set' => ['name' => 'concurrent']], ['session' => $other]);

        $calls = 0;
        $seen = DB::transaction(function () use (&$calls, $other, $user) {
            if (++$calls === 2) {
                $other->commitTransaction(); // transaction kia "nhả khoá" sau lần thử đầu bị WriteConflict
            }

            return User::query()->lockForUpdate()->findOrFail($user->id)->name;
        });

        $this->assertSame(2, $calls);
        $this->assertSame('concurrent', $seen);
        $this->assertArrayNotHasKey('_lock', (array) $mongo->getCollection('users')->findOne(['_id' => $user->id]));
    }

    public function test_a_failed_transaction_does_not_poison_the_connection(): void
    {
        $mongo = DB::connection('mongodb');
        $afterCommit = [];

        try {
            $mongo->transaction(function () use ($mongo): void {
                $mongo->afterCommit(fn () => throw new \LogicException('rolled-back callback must never run'));
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException) {
            // expected
        }
        $this->assertSame(0, $mongo->transactionLevel(), 'a throw must leave no open transaction behind');

        $mongo->transaction(function () use ($mongo, &$afterCommit): void {
            $this->assertSame(1, $mongo->transactionLevel());
            $mongo->afterCommit(function () use (&$afterCommit): void {
                $afterCommit[] = 'committed';
            });
        });
        $this->assertSame(['committed'], $afterCommit);
    }

    public function test_deleting_a_quiz_removes_attempts_and_their_answers(): void
    {
        $lesson = Lesson::create(['title' => 'L', 'slug' => 'l', 'status' => 'published']);
        $quiz = Quiz::forceCreate(['lesson_id' => $lesson->id, 'title' => 'Q']);
        $attempt = Attempt::forceCreate(['quiz_id' => $quiz->id, 'user_id' => User::factory()->create()->id]);
        AttemptAnswer::forceCreate(['attempt_id' => $attempt->id, 'question_id' => 1]);
        $event = LearningEvent::forceCreate(['user_id' => $attempt->user_id, 'attempt_id' => $attempt->id, 'event_type' => 'quiz_answered']);

        $quiz->delete();

        $this->assertSame(0, Attempt::count());
        $this->assertSame(0, AttemptAnswer::count());
        $this->assertNull($event->fresh()->attempt_id);
    }

    public function test_deleting_a_user_cascades_personal_data_nullifies_logs_and_respects_restrict(): void
    {
        $user = User::factory()->create();
        $lesson = Lesson::create(['title' => 'L', 'slug' => 'l', 'status' => 'published']);
        Progress::forceCreate(['user_id' => $user->id, 'lesson_id' => $lesson->id]);
        $audit = OperationsAudit::forceCreate(['actor_id' => $user->id, 'action' => 'x', 'target_type' => 'user', 'target_id' => '1']);
        $alert = SupervisionAlert::forceCreate(['learner_id' => $user->id, 'state' => 'open']);

        try {
            $user->delete();
            $this->fail('SupervisionAlert.learner_id phải chặn việc xoá user (RESTRICT).');
        } catch (DeleteRestrictedException) {
        }
        $this->assertNotNull($user->fresh());
        $this->assertSame(1, Progress::count(), 'restrict được kiểm tra trước khi cascade');

        $alert->delete();
        $user->delete();

        $this->assertNull($user->fresh());
        $this->assertSame(0, Progress::count());
        $this->assertNull($audit->fresh()->actor_id);
    }

    public function test_a_course_with_enrollments_cannot_be_deleted(): void
    {
        $course = Course::create(['title' => 'C', 'slug' => 'c', 'status' => 'draft']);
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'L', 'slug' => 'l', 'status' => 'draft']);
        Enrollment::forceCreate(['user_id' => User::factory()->create()->id, 'course_id' => $course->id]);

        $this->expectException(DeleteRestrictedException::class);
        try {
            $course->delete();
        } finally {
            $this->assertNotNull($lesson->fresh(), 'không cascade khi bị RESTRICT');
        }
    }

    public function test_catalog_external_id_is_unique_per_source_system(): void
    {
        Topic::create(['name' => 'A', 'slug' => 'a', 'external_id' => 'x1', 'source_system' => 'lexilingo']);
        Topic::create(['name' => 'B', 'slug' => 'b', 'external_id' => 'x1', 'source_system' => 'local']);

        $this->expectException(UniqueConstraintViolationException::class);
        Topic::create(['name' => 'C', 'slug' => 'c', 'external_id' => 'x1', 'source_system' => 'lexilingo']);
    }
}
