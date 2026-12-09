<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Append-only franchise audit trail. Do not update or soft-delete rows.
 */
class FranchiseAuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'franchise_audit_logs';

    protected $guarded = ['id'];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'effective_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    /**
     * Historical rows must remain immutable.
     */
    public function save(array $options = [])
    {
        if ($this->exists) {
            throw new \RuntimeException('Franchise audit logs are immutable and cannot be updated.');
        }

        return parent::save($options);
    }

    public function delete()
    {
        throw new \RuntimeException('Franchise audit logs cannot be deleted.');
    }
}
