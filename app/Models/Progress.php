<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Progress extends MongoDocument
{
    protected $table = 'progress';

    protected $fillable = [
        'user_id', 'lesson_id', 'status', 'best_score', 'started_at',
        'vocabulary_completed_at', 'quiz_completed_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'best_score' => 'integer',
            'started_at' => 'datetime',
            'vocabulary_completed_at' => 'datetime',
            'quiz_completed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
