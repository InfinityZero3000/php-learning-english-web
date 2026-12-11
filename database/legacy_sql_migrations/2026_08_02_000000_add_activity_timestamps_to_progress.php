<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('progress', function (Blueprint $table): void {
            $table->timestamp('vocabulary_completed_at')->nullable()->after('started_at');
            $table->timestamp('quiz_completed_at')->nullable()->after('vocabulary_completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('progress', function (Blueprint $table): void {
            $table->dropColumn(['vocabulary_completed_at', 'quiz_completed_at']);
        });
    }
};
