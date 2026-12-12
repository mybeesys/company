<?php

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
// use Modules\Product\Database\Factories\ModifierclassFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class ModifierClass extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'product_modifierclasses';

    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name_ar',
        'name_en',
        'order',
        'active',
        'franchise_id',
    ];

    public function getFillable()
    {
        return $this->fillable;
    }

    public $type = 'modifierClass';

    public $childType = 'modifier';

    public $childKey = 'class_id';

    public function children()
    {
        // Same visibility rules as products: HQ = shared only; franchisee = own + granted/HQ per policy.
        return $this->hasMany(Product::class, 'class_id', 'id')
            ->where('type', 'modifier')
            ->restrictByFranchise('modifier');
    }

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

        // Franchisee: own classes + shared HQ classes that still have visible modifiers.
        return $query->where(function ($outer) use ($user) {
            $outer->where('franchise_id', $user->franchise_id)
                ->orWhere(function ($hq) {
                    $hq->whereNull('franchise_id')
                        ->whereHas('children');
                });
        });
    }

    public function products()
    {
        return $this->hasMany(ProductModifier::class, 'modifier_id', 'id');
    }
}
