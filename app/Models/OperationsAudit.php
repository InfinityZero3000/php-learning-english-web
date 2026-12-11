<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationsAudit extends MongoDocument
{
    // MongoDB: audit nghiệp vụ append-only; before/after_state là document lồng nhau.
    protected $collection = 'operations_audits';

    public const UPDATED_AT = null;

    protected $fillable = [
        'actor_id', 'action', 'target_type', 'target_id', 'request_id',
        'context', 'before_state', 'after_state', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
