<?php

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Category extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'product_categories';

    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name_ar',
        'name_en',
        'parent_id',
        'active',
        'order',
        'franchise_id',
    ];

    public function getFillable()
    {
        return $this->fillable;
    }

    public $type = 'category';

    // public $childType = 'category';
    public $childType = 'subcategory';

    // public $childKey = 'parent_id';
    public $childKey = 'category_id';

    public function scopeRestrictByFranchise($query)
    {
        $user = auth()->user();

        if (! \Modules\Franchise\Support\FranchiseDataAccess::isolationApplies($user)) {
            return $query;
        }

        // Grantor HQ (franchise entitled, no franchise_id): shared catalog only.
        if (! $user || empty($user->franchise_id)) {
            \App\Helpers\FranchiseProductCatalog::constrainToSharedOwner($query);

            return $query;
        }

        $absolute = ! \App\Helpers\FranchiseProductCatalog::restrictsToGrantedProductsOnly($user);
        $allowedProductIds = $absolute
            ? collect()
            : DB::table('franchise_product_permissions')
                ->where('franchise_id', $user->franchise_id)
                ->where('permitted_type', 'product')
                ->pluck('permitted_id');

        // Own franchisee categories always visible (even with zero products yet).
        // Plus shared HQ categories that have sellable products the franchisee may use.
        return $query->where(function ($outer) use ($user, $absolute, $allowedProductIds) {
            $outer->where('franchise_id', $user->franchise_id)
                ->orWhere(function ($hq) use ($user, $absolute, $allowedProductIds) {
                    $hq->whereNull('franchise_id')
                        ->whereHas('products', function ($q) use ($user, $absolute, $allowedProductIds) {
                            $q->where('active', 1)
                                ->where('for_sell', 1)
                                ->where(function ($inner) use ($user, $absolute, $allowedProductIds) {
                                    if ($absolute) {
                                        $inner->whereNull('franchise_id')
                                            ->orWhere('franchise_id', $user->franchise_id);
                                    } else {
                                        $inner->whereIn('id', $allowedProductIds)
                                            ->orWhere('franchise_id', $user->franchise_id);
                                    }
                                });
                        });
                });
        });
    }

    public function children()
    {
        return $this->hasMany(Subcategory::class, 'category_id', 'id')
            ->whereNull('parent_id')
            ->restrictByFranchise();
    }

    public function childrenWithProducts()
    {
        $user = auth()->user();

        return $this->hasMany(Subcategory::class, 'category_id', 'id')
            ->whereNull('parent_id')
            ->where('active', 1)
            ->whereHas('products', function ($query) use ($user) {
                $query->where('for_sell', 1)->where('active', 1);

                if ($user && $user->franchise_id) {
                    $allowedProductIds = DB::table('franchise_product_permissions')
                        ->where('franchise_id', $user->franchise_id)
                        ->where('permitted_type', 'product')
                        ->pluck('permitted_id');

                    $query->where(function ($inner) use ($allowedProductIds, $user) {
                        $inner->whereIn('id', $allowedProductIds)
                            ->orWhere('franchise_id', $user->franchise_id);
                    });
                }
            });
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'category_id', 'id');
    }

    public function subcategories()
    {
        return $this->hasMany(Subcategory::class, 'category_id', 'id')
            ->whereNull('parent_id')
            ->restrictByFranchise();
    }

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->order = OrderGenerator::generateOrder($model->order, null, null, $model->table);
        });
        static::updating(function ($model) {
            $model->order = OrderGenerator::generateOrder($model->order, null, null, $model->table);
        });
    }
}
