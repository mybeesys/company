<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Establishment\Models\Establishment;

class FranchiseFeeAccrual extends Model
{
    protected $table = 'franchise_fee_accruals';

    protected $guarded = ['id'];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'sales_basis_amount' => 'float',
        'fee_amount' => 'float',
        'adjustment_total' => 'float',
        'net_amount' => 'float',
        'rule_snapshot' => 'array',
        'sales_summary' => 'array',
        'calculated_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'invoiced_at' => 'datetime',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function company()
    {
        return $this->belongsTo(FranchiseCompanies::class, 'franchise_company_id');
    }

    public function rule()
    {
        return $this->belongsTo(FranchiseFeeRule::class, 'fee_rule_id');
    }

    public function establishment()
    {
        return $this->belongsTo(Establishment::class, 'establishment_id')
            ->withoutGlobalScope('excludeFranchise');
    }

    public function salesLines()
    {
        return $this->hasMany(FranchiseFeeAccrualSale::class, 'accrual_id');
    }

    public function adjustments()
    {
        return $this->hasMany(FranchiseFeeAdjustment::class, 'accrual_id');
    }

    public static function makeDedupeKey(int $companyId, string $feeType, int $establishmentId, string $start, string $end): string
    {
        return implode(':', [$companyId, $feeType, $establishmentId, $start, $end]);
    }
}
