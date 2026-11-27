<?php

namespace App\Models;

use App\Models\Concerns\CascadesDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Enrollment extends MongoDocument
{
    use CascadesDeletes;

    protected $fillable = ['user_id', 'course_id', 'status', 'enrolled_at', 'completed_at'];

    protected function casts(): array
    {
        return ['enrolled_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(LearningSession::class);
    }

    /** Thay cho FK của schema SQL cũ (xem CascadesDeletes). */
    protected function deleteRules(): array
    {
        return [
            'cascade' => [[LearningSession::class, 'enrollment_id']],
        ];
    }
}
