<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;

class FranchiseFeeAdjustment extends Model
{
    protected $table = 'franchise_fee_adjustments';

    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'float',
        'approved_at' => 'datetime',
    ];

    public function accrual()
    {
        return $this->belongsTo(FranchiseFeeAccrual::class, 'accrual_id');
    }
}
