<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Answer extends MongoDocument
{
    /** Giá trị mặc định của cột SQL cũ (Mongo không có column default). */
    protected $attributes = ['is_correct' => false];

    protected $fillable = ['question_id', 'external_id', 'content', 'is_correct'];

    protected function casts(): array
    {
        return ['is_correct' => 'boolean'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
