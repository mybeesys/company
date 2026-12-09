<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Product\Models\Product;

class FranchiseSupplyOrderLine extends Model
{
    protected $table = 'franchise_supply_order_lines';

    protected $guarded = ['id'];

    protected $casts = [
        'requested_qty' => 'float',
        'approved_qty' => 'float',
        'shipped_qty' => 'float',
        'received_qty' => 'float',
        'discrepancy_qty' => 'float',
        'unit_cost' => 'float',
        'tax_rate' => 'float',
        'tax_inclusive' => 'boolean',
        'vat_value' => 'float',
        'total_before_vat' => 'float',
        'total_after_vat' => 'float',
        'receive_overage_exception' => 'boolean',
    ];

    public function order()
    {
        return $this->belongsTo(FranchiseSupplyOrder::class, 'supply_order_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function refreshDiscrepancy(): void
    {
        $shipped = (float) $this->shipped_qty;
        $received = (float) $this->received_qty;
        $this->discrepancy_qty = round($shipped - $received, 4);
    }
}
