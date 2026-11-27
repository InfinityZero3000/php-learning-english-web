<?php

namespace App\Models;

use App\Models\Concerns\CascadesDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Level extends MongoDocument
{
    use CascadesDeletes, HasFactory;

    /** Giá trị mặc định của cột SQL cũ (Mongo không có column default). */
    protected $attributes = ['sort_order' => 0];

    protected $fillable = ['name', 'slug', 'sort_order'];

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    protected function deleteRules(): array
    {
        return [
            'nullify' => [[Course::class, 'level_id']],
        ];
    }
}
