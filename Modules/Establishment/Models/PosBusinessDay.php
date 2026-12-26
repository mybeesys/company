<?php

declare(strict_types=1);

namespace Modules\Establishment\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Employee\Models\Employee;

class PosBusinessDay extends Model
{
    protected $table = 'pos_business_days';

    protected $guarded = ['id'];

    protected $casts = [
        'business_date' => 'date',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function establishment()
    {
        return $this->belongsTo(Establishment::class, 'establishment_id');
    }

    public function openedBy()
    {
        return $this->belongsTo(Employee::class, 'opened_by');
    }

    public function closedBy()
    {
        return $this->belongsTo(Employee::class, 'closed_by');
    }
}
