<?php

namespace Modules\Establishment\Models;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Employee\Models\Employee;
use Modules\Employee\Models\Payroll;
use Modules\Employee\Models\PosRole;
use Modules\Employee\Models\Shift;
use Modules\Employee\Models\TimeCard;
use Modules\Accounting\Models\AccountingAccount;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Product\Models\CustomMenu;
use Modules\Sales\Models\Coupon;

class Establishment extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'est_establishments';

    /**
     * The attributes that are mass assignable.
     */
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected static function booted()
    {
        /**
         * HQ: hide franchisee branches from normal establishment lists.
         * Franchisee users: see only their own franchise branches (data isolation).
         * Franchise hub still uses withoutGlobalScope('excludeFranchise').
         */
        static::addGlobalScope('excludeFranchise', function (Builder $builder) {
            $user = auth()->user();
            if (! \Modules\Franchise\Support\FranchiseDataAccess::isolationApplies($user)) {
                return;
            }

            if ($user && ! empty($user->franchise_id)) {
                $builder->where('franchise_id', (int) $user->franchise_id);

                return;
            }

            $builder->where(function (Builder $q) {
                $q->whereNull('franchise_id')->orWhere('franchise_id', 0);
            });
        });
    }

    public function posRoles()
    {
        return $this->belongsToMany(PosRole::class, 'emp_employee_establishments_roles', 'establishment_id', 'role_id')->withTimestamps()->withPivot('employee_id');
    }

    public function main()
    {
        return $this->belongsTo(Establishment::class, 'parent_id')->withTrashed();
    }

    public function children()
    {
        return $this->hasMany(Establishment::class, 'parent_id')->withTrashed();
    }

    public function childrenTree()
    {
        return $this->children()->with('childrenTree');
    }

    public function getAllDescendants()
    {
        return $this->children->flatMap(function ($child) {
            return [$child, ...$child->getAllDescendants()];
        });
    }

    public function scopeActive(Builder $query)
    {
        $query->where('is_active', true);
    }

    public function scopeNotMain(Builder $query)
    {
        $query->where('is_main', false);
    }

    /**
     * Leaf-level establishments only — branches with no sub-branches.
     */
    public function scopeLeafLevel(Builder $query)
    {
        $query->whereDoesntHave('children');
    }

    public function employees()
    {
        return $this->hasMany(Employee::class)->withTrashed();
    }

    public function timecards()
    {
        return $this->hasMany(TimeCard::class);
    }

    public function shifts()
    {
        return $this->hasMany(Shift::class);
    }

    public function payrolls()
    {
        return $this->hasMany(Payroll::class);
    }

    public function hasAnyRelation()
    {
        $relationships = [
            'posRoles',
            'employees',
            'timecards',
            'shifts',
            'payrolls',
            'children',
        ];

        foreach ($relationships as $relation) {
            if ($this->$relation()->exists()) {
                return true;
            }
        }

        return false;
    }

    public function franchise()
    {
        return $this->belongsTo(FranchiseCompanies::class, 'franchise_id');
    }

    public function coupons()
    {
        return $this->belongsToMany(Coupon::class, 'sales_coupons_establishments');
    }

    public function customMenus()
    {
        return $this->hasMany(CustomMenu::class, 'station_id', 'id');
    }

    public function estPos()
    {
        return $this->hasMany(EstPos::class, 'establishment_id', 'id');
    }

    public function perpetualInventoryAccount()
    {
        return $this->belongsTo(AccountingAccount::class, 'perpetual_inventory_account_id');
    }

    public function internalConsumptionExpenseAccount()
    {
        return $this->belongsTo(AccountingAccount::class, 'internal_consumption_expense_account_id');
    }

    public function internalConsumptionTypes()
    {
        return $this->hasMany(EstablishmentInternalConsumptionType::class, 'establishment_id');
    }

    public function paymentAccounts()
    {
        return $this->hasMany(EstablishmentPaymentAccount::class, 'establishment_id');
    }

    public function assignedPaymentAccounts()
    {
        return $this->belongsToMany(
            EstablishmentPaymentAccount::class,
            'est_payment_account_establishment',
            'establishment_id',
            'payment_account_id'
        );
    }

    public function serviceFees()
    {
        return $this->hasMany(EstablishmentServiceFee::class, 'establishment_id');
    }

    public function assignedServiceFees()
    {
        return $this->belongsToMany(
            EstablishmentServiceFee::class,
            'est_service_fee_establishment',
            'establishment_id',
            'service_fee_id'
        );
    }

    public function assignedInternalConsumptionTypes()
    {
        return $this->belongsToMany(
            EstablishmentInternalConsumptionType::class,
            'est_internal_consumption_type_establishment',
            'establishment_id',
            'internal_consumption_type_id'
        );
    }
}
