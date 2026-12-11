<?php

namespace App\Models;

use App\Models\Concerns\CascadesDeletes;
use App\Models\Concerns\HasCatalogOwnership;
use App\Support\MongoPivotBelongsToMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Topic extends MongoDocument
{
    use CascadesDeletes, HasCatalogOwnership, HasFactory;

    protected $fillable = [
        'source_system', 'external_id', 'source_fingerprint', 'source_snapshot',
        'local_override_at', 'last_synced_at', 'catalog_revision', 'name', 'slug',
    ];

    protected function casts(): array
    {
        return [
            'source_snapshot' => 'array',
            'local_override_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'catalog_revision' => 'integer',
        ];
    }

    public function courses(): BelongsToMany
    {
        return MongoPivotBelongsToMany::make($this, Course::class, 'course_topic', 'topic_id', 'course_id', 'courses');
    }

    public function vocabularies(): HasMany
    {
        return $this->hasMany(Vocabulary::class);
    }

    protected function deleteRules(): array
    {
        return [
            'pivots' => [['course_topic', 'topic_id']], 'nullify' => [[Vocabulary::class, 'topic_id']],
        ];
    }
}
