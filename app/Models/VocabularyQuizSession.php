<?php

namespace App\Models;

class VocabularyQuizSession extends MongoDocument
{
    protected $fillable = ['user_id', 'quiz_type', 'word_ids', 'answers', 'correct_count', 'incorrect_count', 'status', 'completed_at'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }
}
