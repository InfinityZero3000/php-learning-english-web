<?php

namespace App\Models;

use App\Models\Concerns\CascadesDeletes;
use App\Models\Concerns\HasCatalogOwnership;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends MongoDocument
{
    use CascadesDeletes, HasCatalogOwnership;

    /** Giá trị mặc định của cột SQL cũ (Mongo không có column default). */
    protected $attributes = ['status' => 'draft', 'sort_order' => 0];

    protected $fillable = [
        'course_id', 'source_system', 'external_id', 'source_fingerprint',
        'source_snapshot', 'local_override_at', 'last_synced_at',
        'catalog_revision', 'title', 'description', 'sort_order',
        'icon_url', 'background_color', 'status',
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

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    protected function deleteRules(): array
    {
        return [
            'nullify' => [[Lesson::class, 'unit_id']],
        ];
    }
}
