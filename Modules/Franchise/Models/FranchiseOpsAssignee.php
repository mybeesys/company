<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Employee\Models\Employee;

class FranchiseOpsAssignee extends Model
{
    protected $table = 'franchise_ops_assignees';

    protected $guarded = ['id'];

    public function company()
    {
        return $this->belongsTo(FranchiseCompanies::class, 'franchise_company_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function assignedBy()
    {
        return $this->belongsTo(Employee::class, 'assigned_by');
    }
}
