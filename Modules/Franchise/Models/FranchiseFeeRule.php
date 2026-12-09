<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;

class FranchiseFeeRule extends Model
{
    protected $table = 'franchise_fee_rules';

    protected $guarded = ['id'];

    protected $casts = [
        'percentage' => 'float',
        'fixed_amount' => 'float',
        'minimum_amount' => 'float',
        'tiers' => 'array',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'waiver_from' => 'date',
        'waiver_to' => 'date',
        'waiver_percent' => 'float',
        'temporary_discount_from' => 'date',
        'temporary_discount_to' => 'date',
        'temporary_discount_percent' => 'float',
        'is_active' => 'boolean',
        'sales_basis_overrides' => 'array',
    ];

    public function company()
    {
        return $this->belongsTo(FranchiseCompanies::class, 'franchise_company_id');
    }

    public function contract()
    {
        return $this->belongsTo(FranchiseContract::class, 'contract_id');
    }

    /**
     * Immutable snapshot payload used at accrual time.
     *
     * @return array<string, mixed>
     */
    public function toSnapshot(array $settings = []): array
    {
        return [
            'rule_id' => $this->id,
            'fee_type' => $this->fee_type,
            'calc_method' => $this->calc_method,
            'percentage' => $this->percentage,
            'fixed_amount' => $this->fixed_amount,
            'minimum_amount' => $this->minimum_amount,
            'tiers' => $this->tiers,
            'scope' => $this->scope,
            'effective_from' => optional($this->effective_from)->format('Y-m-d'),
            'effective_to' => optional($this->effective_to)->format('Y-m-d'),
            'waiver_from' => optional($this->waiver_from)->format('Y-m-d'),
            'waiver_to' => optional($this->waiver_to)->format('Y-m-d'),
            'waiver_percent' => $this->waiver_percent,
            'temporary_discount_from' => optional($this->temporary_discount_from)->format('Y-m-d'),
            'temporary_discount_to' => optional($this->temporary_discount_to)->format('Y-m-d'),
            'temporary_discount_percent' => $this->temporary_discount_percent,
            'grantor_account_id' => $this->grantor_account_id,
            'franchisee_account_id' => $this->franchisee_account_id,
            'sales_basis_overrides' => $this->sales_basis_overrides,
            'settings' => $settings,
            'snapshotted_at' => now()->toIso8601String(),
        ];
    }
}
