<?php

namespace App\Models;

use App\Models\Concerns\CascadesDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends MongoDocument
{
    use CascadesDeletes;

    /** Giá trị mặc định của cột SQL cũ (Mongo không có column default). */
    protected $attributes = ['sort_order' => 0];

    protected $fillable = ['quiz_id', 'external_id', 'content', 'explanation', 'sort_order'];

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    protected function deleteRules(): array
    {
        return [
            'cascade' => [[Answer::class, 'question_id']],
        ];
    }
}
