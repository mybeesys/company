<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;

class FranchiseIdempotencyKey extends Model
{
    protected $table = 'franchise_idempotency_keys';

    protected $guarded = ['id'];

    protected $casts = [
        'response_body' => 'array',
        'expires_at' => 'datetime',
    ];

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
