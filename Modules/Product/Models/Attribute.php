<?php

namespace Modules\Product\Models;

use App\Helpers\FranchiseProductCatalog;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
// use Modules\Product\Database\Factories\ModifierFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Attribute extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'product_attributes';

    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name_ar',
        'name_en',
        'order',
        'active',
        'parent_id',
        'franchise_id',
    ];

    public function scopeRestrictByFranchise($query)
    {
        $user = auth()->user();

        if (! \Modules\Franchise\Support\FranchiseDataAccess::isolationApplies($user)) {
            return $query;
        }

        if (! $user || empty($user->franchise_id)) {
            \App\Helpers\FranchiseProductCatalog::constrainToSharedOwner($query);

            return $query;
        }

        // absolute: HQ shared + own franchise rows
        if (! FranchiseProductCatalog::restrictsToGrantedProductsOnly($user)) {
            return $query->where(function ($q) use ($user) {
                $q->whereNull('franchise_id')
                    ->orWhere('franchise_id', $user->franchise_id);
            });
        }

        // request|denied: granted + own
        return $query->where(function ($q) use ($user) {
            $q->where('franchise_id', $user->franchise_id)
                ->orWhereExists(function ($sub) use ($user) {
                    $sub->select(DB::raw(1))
                        ->from('franchise_product_permissions')
                        ->whereColumn('franchise_product_permissions.permitted_id', 'product_attributes.id')
                        ->where('franchise_product_permissions.permitted_type', 'attribute')
                        ->where('franchise_product_permissions.franchise_id', $user->franchise_id);
                });
        });
    }

    public function getFillable()
    {
        return $this->fillable;
    }

    public $type = 'attribute';

    public $parentKey = 'parent_id';

    public function attributeClass()
    {
        return $this->belongsTo(attributeClass::class, 'parent_id', 'id');
    }

    public function products()
    {
        return $this->hasMany(Product_Attribute::class, 'product_id', 'id');
    }
}
