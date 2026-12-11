<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttemptAnswer extends MongoDocument
{
    protected $fillable = [
        'attempt_id', 'question_id', 'answer_id', 'answer_content_snapshot',
        'is_correct', 'explanation_snapshot',
    ];

    protected function casts(): array
    {
        return ['is_correct' => 'boolean'];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class);
    }
}
