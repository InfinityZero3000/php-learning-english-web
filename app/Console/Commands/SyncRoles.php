<?php

namespace App\Console\Commands;

use App\Models\AdminPreference;
use App\Models\InterventionNote;
use App\Models\User;
use App\Services\AdminStore;
use App\Services\AuditSearch;
use App\Services\RoleStores;
use App\Services\TeacherGraph;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\UTCDateTime;

class SyncRoles extends Command
{
    protected $signature = 'nosql:sync-roles {--import-legacy : Import MongoDB notes and old settings and receipts from Elasticsearch and MongoDB}';

    protected $description = 'Prepare role stores, purge deleted accounts and refresh derived teacher/admin data';

    public function handle(TeacherGraph $teacher, AdminStore $admin, AuditSearch $search): int
    {
        if (! RoleStores::enabled()) {
            $this->error('NOSQL_ROLE_STORES disabled.');

            return self::FAILURE;
        }
        $teacher->prepare();
        $admin->prepare();
        if ($this->option('import-legacy')) {
            // Newer Elasticsearch settings take precedence over the original MongoDB snapshot.
            foreach (['preferences', 'reads'] as $kind) {
                $copied = 0;
                foreach ($search->legacy($kind) as $doc) {
                    $user = User::find($doc['user_id']);
                    if (! $user || str_ends_with((string) $user->email, '@example.invalid')) {
                        continue;
                    }
                    if ($kind === 'reads') {
                        $admin->markRead($user->id, $doc['alert_id'], true, $doc['read_at']);
                    } else {
                        $admin->savePreferences($user->id, $doc['settings'], true);
                    }
                    $copied++;
                }
                $this->line("Legacy $kind processed: $copied");
            }
            $max = (int) InterventionNote::max('id');
            DB::connection('mongodb')->getCollection('counters')->updateOne(
                ['_id' => 'intervention_notes'], ['$max' => ['seq' => $max]], ['upsert' => true],
            );
            foreach (InterventionNote::cursor() as $note) {
                $teacher->storeNote($note->toArray(), true);
            }
            foreach (AdminPreference::cursor() as $pref) {
                $admin->savePreferences($pref->user_id, $pref->only(['notifications', 'ui']), true);
            }
            foreach (DB::table('admin_notification_reads')->get() as $row) {
                $admin->markRead($row->user_id, $row->supervision_alert_id, true, Carbon::parse($row->read_at instanceof UTCDateTime
                    ? $row->read_at->toDateTime() : $row->read_at)->toISOString());
            }
        }
        RoleStores::erasePending();
        foreach ($teacher->sync() as $edge => $count) {
            $this->line("$edge $count");
        }
        $this->line('Cassandra daily audits '.$admin->syncDaily());
        $search->prepare();
        $this->line('Elasticsearch indexed audits '.$search->syncAudits());

        return self::SUCCESS;
    }
}
