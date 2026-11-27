<?php

namespace App\Models;

use App\Models\Concerns\CascadesDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LearningSession extends MongoDocument
{
    use CascadesDeletes;

    protected $fillable = [
        'enrollment_id', 'user_id', 'course_id', 'lesson_id', 'status',
        'started_at', 'completed_at', 'summary',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(LearningEvent::class);
    }

    /** Thay cho FK của schema SQL cũ (xem CascadesDeletes). */
    protected function deleteRules(): array
    {
        return [
            'nullify' => [[LearningEvent::class, 'learning_session_id']],
        ];
    }
}
