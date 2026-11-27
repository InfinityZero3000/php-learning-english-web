<?php

namespace Tests;

use App\Models\Role;
use App\Support\MongoIndexes;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // MongoDB không có RefreshDatabase: xoá documents của mọi collection (giữ index, nhất là unique) rồi seed role hệ thống.
        static $indexed = false;
        if (! $indexed) {
            MongoIndexes::ensure();
            $indexed = true;
        }
        $mongo = DB::connection('mongodb');
        foreach ($mongo->getDatabase()->listCollectionNames() as $collection) {
            $mongo->getCollection($collection)->deleteMany([]);
        }
        foreach (['admin' => 'Admin', 'learner' => 'Learner', 'teacher' => 'Teacher', 'super_admin' => 'Super Admin'] as $slug => $name) {
            Role::create(['slug' => $slug, 'name' => $name]);
        }
    }

    public function actingAs(Authenticatable $user, $guard = null)
    {
        $admin = method_exists($user, 'hasRole') && $user->hasRole('admin', 'super_admin');
        if ($admin) {
            $email = strtolower((string) $user->email);
            $role = $user->hasRole('super_admin') ? 'super_admin_emails' : 'admin_emails';
            config()->set("admin_access.{$role}", [$email]);
            config()->set('admin_access.'.($role === 'admin_emails' ? 'super_admin_emails' : 'admin_emails'), []);
            $user->forceFill(['google_id' => 'test-google-'.$user->getAuthIdentifier(), 'auth_provider' => 'google'])->save();
        }

        $result = parent::actingAs($user, $guard);
        if ($admin) {
            $this->startSession();
            $session = $this->app['session']->driver();
            $session->invalidate();
            $session->put('google_admin', [
                'user_id' => $user->getAuthIdentifier(),
                'subject' => $user->google_id,
                'email' => $email,
            ]);
            $session->put('google_admin_reauthenticated_at', now()->timestamp);
            $session->put('google_admin_reauthenticated', [
                'user_id' => $user->getAuthIdentifier(),
                'subject' => $user->google_id,
                'session_id' => $session->getId(),
                'at' => now()->timestamp,
            ]);
            $this->withCookie((string) config('session.cookie'), $session->getId());
            $this->withCredentials();
        }

        return $result;
    }
}
