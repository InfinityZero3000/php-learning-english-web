<?php

namespace App\Models;

use App\Models\Concerns\CascadesDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quiz extends MongoDocument
{
    use CascadesDeletes;

    /** Giá trị mặc định của cột SQL cũ (Mongo không có column default). */
    protected $attributes = ['status' => 'draft', 'passing_score' => 60];

    protected $fillable = ['lesson_id', 'external_id', 'title', 'passing_score', 'status'];

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    public function hasActiveAttempts(): bool
    {
        return $this->attempts()->where('status', 'active')->exists();
    }

    protected function deleteRules(): array
    {
        return [
            'cascade' => [[Question::class, 'quiz_id'], [Attempt::class, 'quiz_id']],
        ];
    }
}
