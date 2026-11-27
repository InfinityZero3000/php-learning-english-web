<?php

use App\Support\MongoIndexes;
use Illuminate\Database\Migrations\Migration;

// Áp dụng thay đổi của MongoIndexes cho DB đã migrate: catalog unique theo (source_system, external_id)
// như schema SQL, xoá index external_id_unique cũ. ensure() idempotent.
return new class extends Migration
{
    public function up(): void
    {
        MongoIndexes::ensure();
    }

    public function down(): void {}
};
