<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Employee\Models\Employee;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Support\FranchiseVisitStatuses;

class FranchiseVisit extends Model
{
    protected $table = 'franchise_visits';

    protected $guarded = ['id'];

    protected $casts = [
        'template_snapshot' => 'array',
        'summary' => 'array',
        'visited_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function company()
    {
        return $this->belongsTo(FranchiseCompanies::class, 'franchise_company_id');
    }

    public function establishment()
    {
        return $this->belongsTo(Establishment::class, 'establishment_id')
            ->withoutGlobalScope('excludeFranchise');
    }

    public function supervisor()
    {
        return $this->belongsTo(Employee::class, 'supervisor_id');
    }

    public function results()
    {
        return $this->hasMany(FranchiseVisitResult::class, 'visit_id')->orderBy('sort_order');
    }

    public function isEditable(): bool
    {
        return FranchiseVisitStatuses::isEditable((string) $this->status);
    }

    public function isLocked(): bool
    {
        return FranchiseVisitStatuses::isLocked((string) $this->status);
    }
}
