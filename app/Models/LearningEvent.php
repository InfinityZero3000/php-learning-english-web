<?php

namespace App\Models;

use App\Models\Concerns\CascadesDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Relations\HasMany;

class LearningEvent extends MongoDocument
{
    use CascadesDeletes;

    // MongoDB: sự kiện học là document append-only, metadata lồng nhau; unique(request_id) giữ idempotency.
    protected $collection = 'learning_events';

    protected $fillable = [
        'learning_session_id', 'user_id', 'attempt_id', 'vocabulary_review_id',
        'event_type', 'request_id', 'response', 'is_correct', 'hint_level',
        'pronunciation_score', 'duration_ms', 'occurred_at', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'pronunciation_score' => 'float',
            'occurred_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(LearningSession::class, 'learning_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class);
    }

    public function vocabularyReview(): BelongsTo
    {
        return $this->belongsTo(VocabularyReview::class);
    }

    public function assistanceResults(): HasMany
    {
        return $this->hasMany(LearningAssistanceResult::class);
    }

    /** Thay cho FK của schema SQL cũ (xem CascadesDeletes). */
    protected function deleteRules(): array
    {
        return [
            'cascade' => [[LearningAssistanceResult::class, 'learning_event_id']],
        ];
    }
}
