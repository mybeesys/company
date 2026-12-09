<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\ClientsAndSuppliers\Models\Contact;
use Modules\Establishment\Models\Establishment;

// use Modules\Franchise\Database\Factories\FranchiseCompaniesFactory;

class FranchiseCompanies extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $table = 'franchise_companies';

    protected $guarded = ['id'];

    public function contracts()
    {
        return $this->hasMany(FranchiseContract::class, 'franchise_id');
    }

    public function scopeWithoutContracts($query)
    {
        return $query->has('contracts', '=', 0);
    }

    public function activeContract()
    {
        return $this->hasOne(FranchiseContract::class, 'franchise_id')->where('status', 'active');
    }

    public function branches()
    {
        return $this->hasMany(Establishment::class, 'franchise_id')
            ->withoutGlobalScope('excludeFranchise');
    }

    public function customerContact()
    {
        return $this->belongsTo(Contact::class, 'customer_contact_id');
    }

    public function supplierContact()
    {
        return $this->belongsTo(Contact::class, 'supplier_contact_id');
    }

    public function referenceLinks()
    {
        return $this->hasMany(FranchiseReferenceLink::class, 'franchise_id');
    }
}
