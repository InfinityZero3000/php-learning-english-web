<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningAssistanceResult extends MongoDocument
{
    // MongoDB: kết quả AI hỗ trợ (diagnosis/hints lồng nhau) gắn với learning_events.
    protected $collection = 'learning_assistance_results';

    protected $fillable = [
        'learning_event_id', 'request_id', 'source', 'status', 'schema_version',
        'diagnosis', 'feedback', 'hints', 'degraded_reason', 'metadata',
    ];

    // diagnosis/hints/metadata: không cast 'array' (sẽ lưu thành chuỗi JSON) — BSON lưu document/array lồng nhau gốc.

    public function event(): BelongsTo
    {
        return $this->belongsTo(LearningEvent::class, 'learning_event_id');
    }
}
