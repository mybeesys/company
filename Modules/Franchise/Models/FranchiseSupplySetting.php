<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;

class FranchiseSupplySetting extends Model
{
    protected $table = 'franchise_supply_settings';

    protected $guarded = ['id'];

    protected $casts = [
        'supply_allow_direct_approval_adjustment' => 'boolean',
        'supply_auto_close_discrepancy' => 'boolean',
        'supply_copy_supplier_cost' => 'boolean',
    ];
}
