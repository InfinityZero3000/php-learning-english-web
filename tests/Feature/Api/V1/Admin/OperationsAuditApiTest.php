<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Models\AuditLog;
use App\Models\OperationsAudit;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsAuditApiTest extends TestCase
{
    public function test_unified_audit_feed_merges_legacy_and_operations_entries_sorted_by_time(): void
    {
        $this->seed();
        $superAdmin = $this->user('super_admin');
        $admin = $this->user('admin');

        AuditLog::record($admin, 'USER_LOCKED', 'User #999', 'Locked account someone@example.com');
        OperationsAudit::create([
            'actor_id' => $admin->id, 'action' => 'content.published', 'target_type' => 'course',
            'target_id' => '1', 'request_id' => (string) Str::uuid(),
            'context' => [], 'occurred_at' => now('UTC')->addSecond(),
        ]);

        $response = $this->actingAs($superAdmin)->getJson('/api/v1/admin/operations/audit-events')
            ->assertOk();

        $actions = $response->json('data.*.action');
        $sources = $response->json('data.*.source');
        $this->assertSame(['content.published', 'USER_LOCKED'], $actions);
        $this->assertSame(['operations', 'legacy'], $sources);
        $this->assertSame(2, $response->json('meta.total'));
    }

    public function test_regular_admin_cannot_access_the_unified_audit_feed(): void
    {
        $this->seed();
        $admin = $this->user('admin');

        $this->actingAs($admin)->getJson('/api/v1/admin/operations/audit-events')->assertForbidden();
    }

    public function test_search_filter_matches_across_both_sources(): void
    {
        $this->seed();
        $superAdmin = $this->user('super_admin');
        $admin = $this->user('admin');

        AuditLog::record($admin, 'USER_LOCKED', 'User #999', 'Locked account target@example.com');
        OperationsAudit::create([
            'actor_id' => $admin->id, 'action' => 'content.published', 'target_type' => 'course',
            'target_id' => '1', 'request_id' => (string) Str::uuid(),
            'context' => [], 'occurred_at' => now('UTC'),
        ]);

        $this->actingAs($superAdmin)
            ->getJson('/api/v1/admin/operations/audit-events?search=target%40example.com')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'USER_LOCKED');
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('slug', $role)->value('id')]);
    }
}
