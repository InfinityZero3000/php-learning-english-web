<?php

namespace Tests\Feature\Api\V1;

use App\Models\AdminImportRun;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminUserApiTest extends TestCase
{
    public function test_admin_can_list_users_but_cannot_manage_roles_or_teacher_scope(): void
    {
        $this->seed();
        $admin = $this->user('admin');

        $this->actingAs($admin)->getJson('/api/v1/admin/users')->assertOk();
        $this->getJson('/api/v1/admin/roles')->assertForbidden();
        $this->getJson('/api/v1/admin/operations/teacher-assignments')->assertForbidden();
    }

    public function test_super_admin_can_change_role_and_assign_teacher_scope(): void
    {
        $this->seed();
        $superAdmin = $this->user('super_admin');
        $teacher = $this->user('learner');
        $learner = $this->user('learner');
        $scopeRequestId = (string) Str::uuid();

        $this->actingAs($superAdmin)->withHeader('X-Request-ID', (string) Str::uuid())
            ->putJson("/api/v1/admin/users/{$teacher->id}/role", [
                'role' => 'teacher',
            ])->assertOk()->assertJsonPath('data.role', 'teacher');
        $this->withHeader('X-Request-ID', $scopeRequestId)
            ->postJson('/api/v1/admin/operations/teacher-assignments', [
                'teacher_id' => $teacher->id, 'learner_id' => $learner->id,
            ])->assertCreated()->assertJsonPath('data.learner.id', $learner->id);
        $this->withHeader('X-Request-ID', $scopeRequestId)
            ->postJson('/api/v1/admin/operations/teacher-assignments', [
                'teacher_id' => $teacher->id, 'learner_id' => $learner->id,
            ])->assertOk()->assertJsonPath('data.learner.id', $learner->id);
        $this->assertDatabaseHas('teacher_assignments', [
            'teacher_id' => $teacher->id, 'learner_id' => $learner->id,
        ]);
        $this->withHeader('X-Request-ID', (string) Str::uuid())
            ->putJson("/api/v1/admin/users/{$learner->id}/role", [
                'role' => 'admin',
            ])->assertOk();
        $this->assertDatabaseMissing('teacher_assignments', [
            'teacher_id' => $teacher->id, 'learner_id' => $learner->id,
        ]);
        $this->assertDatabaseCount('operations_audits', 3, 'mongodb');
    }

    public function test_role_and_scope_mutations_authorize_before_requiring_fresh_google_verification(): void
    {
        $this->seed();
        $target = $this->user('learner');
        $teacher = $this->user('teacher');

        $this->actingAs($this->user('admin'));
        session()->forget('google_admin_reauthenticated');
        $this->withHeader('X-Request-ID', (string) Str::uuid())
            ->putJson("/api/v1/admin/users/{$target->id}/role", ['role' => 'teacher'])
            ->assertForbidden();
        $this->withHeader('X-Request-ID', (string) Str::uuid())
            ->postJson('/api/v1/admin/operations/teacher-assignments', [
                'teacher_id' => $teacher->id, 'learner_id' => $target->id,
            ])->assertForbidden();

        $super = $this->user('super_admin');
        $this->actingAs($super);
        session()->put('google_admin_reauthenticated.at', now()->subMinutes(16)->timestamp);
        $this->withHeader('X-Request-ID', (string) Str::uuid())
            ->putJson("/api/v1/admin/users/{$target->id}/role", ['role' => 'teacher'])
            ->assertStatus(428)->assertJsonPath('message', 'Recent Google verification is required.');

        $this->actingAs($super);
        session()->put('google_admin_reauthenticated.subject', 'another-google-subject');
        $this->withHeader('X-Request-ID', (string) Str::uuid())
            ->postJson('/api/v1/admin/operations/teacher-assignments', [
                'teacher_id' => $teacher->id, 'learner_id' => $target->id,
            ])->assertStatus(428);

        $this->actingAs($super)->withHeader('X-Request-ID', (string) Str::uuid())
            ->putJson("/api/v1/admin/users/{$target->id}/role", ['role' => 'teacher'])
            ->assertOk()->assertJsonPath('data.role', 'teacher');
        $this->assertDatabaseMissing('teacher_assignments', ['learner_id' => $target->id]);
    }

    public function test_only_super_admin_can_create_or_delete_users(): void
    {
        $this->seed();
        $admin = $this->user('admin');
        $target = $this->user('learner');

        $this->actingAs($admin)->withHeader('X-Request-ID', (string) Str::uuid())
            ->postJson('/api/v1/admin/users', [
                'name' => 'New User', 'email' => 'new-user@example.com', 'password' => 'password123', 'role' => 'learner',
            ])->assertForbidden();
        $this->withHeader('X-Request-ID', (string) Str::uuid())
            ->deleteJson("/api/v1/admin/users/{$target->id}")->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'new-user@example.com']);
        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function test_super_admin_can_create_and_delete_a_user(): void
    {
        $this->seed();
        $superAdmin = $this->user('super_admin');

        $created = $this->actingAs($superAdmin)->withHeader('X-Request-ID', (string) Str::uuid())
            ->postJson('/api/v1/admin/users', [
                'name' => 'New User', 'email' => 'new-user@example.com', 'password' => 'password123', 'role' => 'learner',
            ])->assertCreated()->assertJsonPath('data.email', 'new-user@example.com')->json('data');
        $this->assertDatabaseHas('users', ['id' => $created['id'], 'email' => 'new-user@example.com']);
        $this->assertNotNull($created['email_verified_at'], 'Admin-created users should be pre-verified.');

        $this->withHeader('X-Request-ID', (string) Str::uuid())
            ->deleteJson("/api/v1/admin/users/{$created['id']}")->assertNoContent();
        $this->assertDatabaseMissing('users', ['id' => $created['id']]);
        $this->assertDatabaseCount('operations_audits', 2, 'mongodb');
    }

    public function test_super_admin_cannot_delete_own_account(): void
    {
        $this->seed();
        $superAdmin = $this->user('super_admin');

        $this->actingAs($superAdmin)->withHeader('X-Request-ID', (string) Str::uuid())
            ->deleteJson("/api/v1/admin/users/{$superAdmin->id}")
            ->assertUnprocessable()->assertJsonValidationErrors('user');
        $this->assertDatabaseHas('users', ['id' => $superAdmin->id]);
    }

    public function test_deleting_a_user_with_related_records_returns_a_clean_error_instead_of_a_crash(): void
    {
        $this->seed();
        $superAdmin = $this->user('super_admin');
        $actor = $this->user('admin');
        AdminImportRun::create([
            'request_id' => (string) Str::uuid(), 'entity' => 'courses', 'payload_fingerprint' => str_repeat('a', 64),
            'actor_id' => $actor->id, 'status' => 'pending', 'requested_limit' => 10,
        ]);

        $this->actingAs($superAdmin)->withHeader('X-Request-ID', (string) Str::uuid())
            ->deleteJson("/api/v1/admin/users/{$actor->id}")
            ->assertUnprocessable()->assertJsonValidationErrors('user');
        $this->assertDatabaseHas('users', ['id' => $actor->id]);
    }

    public function test_admin_can_lock_and_unlock_a_learner_idempotently(): void
    {
        $this->seed();
        $admin = $this->user('admin');
        $learner = $this->user('learner');
        DB::table('sessions')->insert([
            'id' => 'v1-learner-session', 'user_id' => $learner->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'test', 'payload' => '', 'last_activity' => time(),
        ]);
        $requestId = (string) Str::uuid();

        $this->actingAs($admin)->withHeader('X-Request-ID', $requestId)
            ->putJson("/api/v1/admin/users/{$learner->id}/lock")
            ->assertOk()->assertJsonPath('data.locked', true);
        $this->assertNotNull($learner->fresh()->locked_at);
        $this->assertDatabaseMissing('sessions', ['id' => 'v1-learner-session']);

        // Idempotent replay with the same request id does not re-audit.
        $this->withHeader('X-Request-ID', $requestId)
            ->putJson("/api/v1/admin/users/{$learner->id}/lock")
            ->assertOk()->assertJsonPath('data.locked', true);
        $this->assertDatabaseCount('operations_audits', 1, 'mongodb');

        $this->withHeader('X-Request-ID', (string) Str::uuid())
            ->putJson("/api/v1/admin/users/{$learner->id}/unlock")
            ->assertOk()->assertJsonPath('data.locked', false);
        $this->assertNull($learner->fresh()->locked_at);
        $this->assertDatabaseCount('operations_audits', 2, 'mongodb');
    }

    public function test_admin_cannot_lock_own_account_via_v1(): void
    {
        $this->seed();
        $admin = $this->user('admin');

        $this->actingAs($admin)->withHeader('X-Request-ID', (string) Str::uuid())
            ->putJson("/api/v1/admin/users/{$admin->id}/lock")
            ->assertUnprocessable()->assertJsonValidationErrors('user');
        $this->assertNull($admin->fresh()->locked_at);
    }

    public function test_locking_the_last_active_admin_is_blocked_via_v1(): void
    {
        $this->seed();
        User::where('email', 'admin@example.com')->update(['locked_at' => now()]);
        $staleAdminActor = $this->user('admin');
        $staleAdminActor->forceFill(['locked_at' => now()])->save();
        $onlyActiveAdmin = $this->user('admin');

        $this->actingAs($staleAdminActor)->withHeader('X-Request-ID', (string) Str::uuid())
            ->putJson("/api/v1/admin/users/{$onlyActiveAdmin->id}/lock")
            ->assertUnprocessable()->assertJsonValidationErrors('user');
        $this->assertNull($onlyActiveAdmin->fresh()->locked_at);
    }

    private function user(string $role): User
    {
        return User::factory()->create([
            'role_id' => Role::where('slug', $role)->value('id'),
        ]);
    }
}
