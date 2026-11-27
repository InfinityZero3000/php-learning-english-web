<?php

use App\Models\Role;
use App\Support\MongoIndexes;
use Illuminate\Database\Migrations\Migration;

// MongoDB không có schema: migration này tạo toàn bộ index (unique = ràng buộc cũ của SQL, index truy vấn)
// và seed 4 role hệ thống (trước đây nằm trong migration backfill_system_roles).
return new class extends Migration
{
    public function up(): void
    {
        MongoIndexes::ensure();

        foreach (['admin' => 'Admin', 'learner' => 'Learner', 'teacher' => 'Teacher', 'super_admin' => 'Super Admin'] as $slug => $name) {
            Role::firstOrCreate(['slug' => $slug], ['name' => $name]);
        }
    }

    public function down(): void {}
};
