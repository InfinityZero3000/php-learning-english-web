<?php

namespace App\Models;

use App\Models\Concerns\CascadesDeletes;
use App\Models\Concerns\HasCatalogOwnership;
use App\Support\MongoPivotBelongsToMany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lesson extends MongoDocument
{
    use CascadesDeletes, HasCatalogOwnership;

    /** Giá trị mặc định của cột SQL cũ (Mongo không có column default). */
    protected $attributes = ['status' => 'draft', 'sort_order' => 0, 'xp_reward' => 0];

    protected $fillable = [
        'course_id', 'unit_id', 'source_system', 'external_id',
        'source_fingerprint', 'source_snapshot', 'local_override_at',
        'last_synced_at', 'catalog_revision', 'title', 'slug', 'content',
        'sort_order', 'status', 'lesson_type', 'estimated_minutes',
        'xp_reward', 'pass_threshold',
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

    /** Same visibility rule as CourseLearningPath::candidates(): published lesson in a published course and unit. */
    public function scopeVisibleToLearners(Builder $query): void
    {
        $query->where('status', 'published')
            ->whereHas('course', fn (Builder $course) => $course->where('status', 'published'))
            ->where(fn (Builder $unit) => $unit->whereNull('unit_id')
                ->orWhereHas('unit', fn (Builder $q) => $q->where('status', 'published')));
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function vocabularies(): HasMany
    {
        return $this->hasMany(Vocabulary::class);
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    public function prerequisites(): BelongsToMany
    {
        return MongoPivotBelongsToMany::make($this, self::class, 'lesson_prerequisites', 'lesson_id', 'prerequisite_lesson_id', 'prerequisites');
    }

    public function dependentLessons(): BelongsToMany
    {
        return MongoPivotBelongsToMany::make($this, self::class, 'lesson_prerequisites', 'prerequisite_lesson_id', 'lesson_id', 'dependentLessons');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(Progress::class);
    }

    protected function deleteRules(): array
    {
        return [
            'cascade' => [[Quiz::class, 'lesson_id'], [Progress::class, 'lesson_id'], [Bookmark::class, 'lesson_id']],
            'pivots' => [['lesson_prerequisites', 'lesson_id'], ['lesson_prerequisites', 'prerequisite_lesson_id']],
            'nullify' => [[Vocabulary::class, 'lesson_id'], [LearningSession::class, 'lesson_id']],
        ];
    }
}
