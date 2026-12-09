<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Establishment\Models\Establishment;

class FranchiseSupplyOrder extends Model
{
    protected $table = 'franchise_supply_orders';

    protected $guarded = ['id'];

    protected $casts = [
        'discrepancy_summary' => 'array',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'shipped_at' => 'datetime',
        'received_at' => 'datetime',
        'closed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'grantor_stock_linked_at' => 'datetime',
    ];

    public function lines()
    {
        return $this->hasMany(FranchiseSupplyOrderLine::class, 'supply_order_id')->orderBy('sort_order');
    }

    public function company()
    {
        return $this->belongsTo(FranchiseCompanies::class, 'franchise_company_id');
    }

    public function establishment()
    {
        return $this->belongsTo(Establishment::class, 'establishment_id')
            ->withoutGlobalScope('excludeFranchise');
    }

    public function hasStockLink(): bool
    {
        return $this->grantor_stock_ref_type !== null && $this->grantor_stock_ref_id !== null;
    }

    public function hasBillingLink(): bool
    {
        return $this->billing_document_type !== null && $this->billing_document_id !== null;
    }

    public function hasPurchaseBillingLink(): bool
    {
        return $this->billing_purchase_document_type !== null && $this->billing_purchase_document_id !== null;
    }
}
