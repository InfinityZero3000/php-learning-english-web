<?php

namespace App\Models;

use App\Models\Concerns\CascadesDeletes;
use App\Support\MongoPivotBelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class VocabularyDeck extends MongoDocument
{
    use CascadesDeletes;

    /** Giá trị mặc định của cột SQL cũ (Mongo không có column default). */
    protected $attributes = ['is_public' => false];

    protected $fillable = ['name', 'slug', 'description', 'is_public'];

    protected function casts(): array
    {
        return ['is_public' => 'boolean'];
    }

    public function vocabularies(): BelongsToMany
    {
        return MongoPivotBelongsToMany::make($this, Vocabulary::class, 'vocabulary_deck_vocabulary', 'vocabulary_deck_id', 'vocabulary_id', 'vocabularies')
            ->withPivot('sort_order')->orderByPivot('sort_order');
    }

    protected function deleteRules(): array
    {
        return [
            'pivots' => [['vocabulary_deck_vocabulary', 'vocabulary_deck_id']],
        ];
    }
}
