<?php

declare(strict_types=1);

namespace Modules\Establishment\Models;

use Illuminate\Database\Eloquent\Model;

class CashierOrderRecycled extends Model
{
    protected $table = 'cashier_order_recycled';

    protected $guarded = ['id'];
}
