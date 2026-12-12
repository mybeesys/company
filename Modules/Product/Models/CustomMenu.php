<?php

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Modules\Establishment\Models\Establishment;

class CustomMenu extends Model
{
    use HasFactory;
    use SoftDeletes;

    // If the table name does not follow Laravel's conventions,
    // specify it here (e.g., if your table name is 'your_table_name')
    protected $table = 'product_custom_menus';

    // Specify the primary key if it is not 'id'
    protected $primaryKey = 'id';

    // If you want to allow mass assignment, define the fillable fields
    protected $fillable = [
        'name_en',
        'name_ar',
        'application_type',
        'mode',
        'station_id', // establishment_id
        'active',
        'price_tier_id',
        'franchise_id',
        // add more fields as needed
    ];

    public function scopeRestrictByFranchise($query)
    {
        $user = auth()->user();

        if (! \Modules\Franchise\Support\FranchiseDataAccess::isolationApplies($user)) {
            return $query;
        }

        // Grantor HQ: shared menus only.
        if (! $user || empty($user->franchise_id)) {
            \App\Helpers\FranchiseProductCatalog::constrainToSharedOwner($query);

            return $query;
        }

        // absolute: shared HQ + own
        if (! \App\Helpers\FranchiseProductCatalog::restrictsToGrantedProductsOnly($user)) {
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
                        ->from('franchise_custom_menu_permissions')
                        ->whereColumn('franchise_custom_menu_permissions.custom_menu_id', 'product_custom_menus.id')
                        ->where('franchise_custom_menu_permissions.franchise_id', $user->franchise_id);
                });
        });
    }

    public function getFillable()
    {
        return $this->fillable;
    }

    public $type = 'customMenu';
    // Define relationships here (if any)

    public function dates()
    {
        return $this->hasMany(CustomMenuTime::class, 'custommenu_id', 'id');
    }

    public function products()
    {
        return $this->hasMany(CustomMenuItem::class, 'custommenu_id', 'id');
    }
}
