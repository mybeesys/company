<?php

declare(strict_types=1);

namespace Modules\Establishment\Models;

use Illuminate\Database\Eloquent\Model;

class CashierOrderSequence extends Model
{
    protected $table = 'cashier_order_sequences';

    protected $guarded = ['id'];
}
