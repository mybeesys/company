<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;

class FranchiseVisitResult extends Model
{
    protected $table = 'franchise_visit_results';

    protected $guarded = ['id'];

    protected $casts = [
        'is_critical' => 'bool',
        'requires_note' => 'bool',
        'closed_at' => 'datetime',
    ];

    public function visit()
    {
        return $this->belongsTo(FranchiseVisit::class, 'visit_id');
    }
}
