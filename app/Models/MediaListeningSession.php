<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaListeningSession extends MongoDocument
{
    // MongoDB: phiên nghe/shadowing: tài liệu cập nhật thường xuyên theo user.
    protected $collection = 'media_listening_sessions';

    // Mặc định thay cho DEFAULT của cột SQL cũ.
    protected $attributes = [
        'source' => 'youtube', 'position_seconds' => 0, 'duration_seconds' => 0,
        'watched_percentage' => 0, 'shadowing_attempts' => 0, 'status' => 'active',
    ];

    protected $fillable = [
        'user_id', 'source', 'external_id', 'title', 'channel', 'thumbnail_url',
        'position_seconds', 'duration_seconds', 'watched_percentage',
        'shadowing_attempts', 'best_pronunciation_score', 'status', 'completed_at',
    ];

    protected function casts(): array
    {
        return ['best_pronunciation_score' => 'float', 'completed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
