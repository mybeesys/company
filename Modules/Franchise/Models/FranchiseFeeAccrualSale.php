<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;

class FranchiseFeeAccrualSale extends Model
{
    protected $table = 'franchise_fee_accrual_sales';

    protected $guarded = ['id'];

    protected $casts = [
        'transaction_date' => 'date',
        'amount_before_tax' => 'float',
        'amount_contribution' => 'float',
    ];

    public function accrual()
    {
        return $this->belongsTo(FranchiseFeeAccrual::class, 'accrual_id');
    }
}
