<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;

class FranchiseFeeSetting extends Model
{
    protected $table = 'franchise_fee_settings';

    protected $guarded = ['id'];

    protected $casts = [
        'exclude_shipping' => 'boolean',
        'exclude_tips' => 'boolean',
        'exclude_cancelled' => 'boolean',
        'exclude_service_fees' => 'boolean',
        'exclude_internal_consumption' => 'boolean',
        'excluded_channels' => 'array',
        'excluded_product_ids' => 'array',
    ];
}
