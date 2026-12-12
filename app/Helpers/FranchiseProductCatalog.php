<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Franchise\Support\FranchiseDataAccess;

/**
 * Grantor (مانح): franchise with product_permission "absolute" uses the full HQ catalog.
 * Grantee (ممنوح): "request" limits lists to franchise_product_permissions + own franchise rows.
 * "denied" forbids creating new catalog items on the backend (not UI-only).
 */
final class FranchiseProductCatalog
{
    /** Canonical product.type / permitted_type for ingredients in My Bee. */
    public const INGREDIENT_TYPE = 'ingredint';

    /** Legacy / UI alias still present in grants and manage screens. */
    public const INGREDIENT_TYPE_ALIAS = 'ingredient';

    /** HQ / normal users: uniqueness stays table-wide (legacy behaviour). */
    public const UNIQUENESS_HQ_GLOBAL = 'hq_global';

    /** Franchisee absolute: collide with own rows + shared HQ catalog (franchise_id NULL). */
    public const UNIQUENESS_FRANCHISEE_ABSOLUTE = 'franchisee_absolute';

    /** Franchisee request: collide with own rows + granted permission ids only. */
    public const UNIQUENESS_FRANCHISEE_REQUEST = 'franchisee_request';

    public static function permissionOf(?object $user): string
    {
        if (! $user || empty($user->franchise_id)) {
            return 'absolute';
        }

        $permission = (string) ($user->franchise?->product_permission ?? 'request');

        return in_array($permission, ['absolute', 'request', 'denied'], true)
            ? $permission
            : 'request';
    }

    public static function restrictsToGrantedProductsOnly(?object $user): bool
    {
        return self::permissionOf($user) !== 'absolute';
    }

    public static function isDenied(?object $user): bool
    {
        return self::permissionOf($user) === 'denied';
    }

    public static function canCreateCatalogItems(?object $user): bool
    {
        if (! $user || empty($user->franchise_id)) {
            return true;
        }

        return ! self::isDenied($user);
    }

    /**
     * Hard backend gate for product / ingredient / modifier / attribute / category / menu creates.
     */
    public static function assertCanCreateCatalogItems(?object $user = null): void
    {
        $user = $user ?? auth()->user();
        if (! self::canCreateCatalogItems($user)) {
            abort(403, __('franchise::lang.product_create_denied'));
        }
    }

    /**
     * Normalize permitted_type for new storage. Ingredient aliases → canonical `ingredint`.
     */
    public static function normalizePermittedType(string $type): string
    {
        $type = trim($type);
        if ($type === self::INGREDIENT_TYPE_ALIAS) {
            return self::INGREDIENT_TYPE;
        }

        return $type;
    }

    public static function isIngredientType(string $type): bool
    {
        return in_array($type, [self::INGREDIENT_TYPE, self::INGREDIENT_TYPE_ALIAS], true);
    }

    /**
     * Expand a permitted_type (or list) so queries match both `ingredient` and `ingredint`.
     *
     * @param  string|array<int, string>  $permittedType
     * @return list<string>
     */
    public static function expandPermittedTypes(string|array $permittedType): array
    {
        $types = is_array($permittedType) ? $permittedType : [$permittedType];
        $expanded = [];

        foreach ($types as $type) {
            $type = (string) $type;
            if ($type === '') {
                continue;
            }
            $expanded[] = $type;
            if (self::isIngredientType($type)) {
                $expanded[] = self::INGREDIENT_TYPE;
                $expanded[] = self::INGREDIENT_TYPE_ALIAS;
            }
        }

        return array_values(array_unique($expanded));
    }

    /**
     * Shared HQ / non-franchise rows (NULL or 0). Used only when isolation applies.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query
     */
    public static function constrainToSharedOwner($query, string $column = 'franchise_id'): void
    {
        $query->where(function ($q) use ($column) {
            $q->whereNull($column)->orWhere($column, 0);
        });
    }

    /**
     * List isolation for product catalog trees.
     * Tenants without the franchise module skip all franchise_id filters.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  string|array<int, string>|null  $permittedType  product/ingredient/modifier grants; null = own+shared
     */
    public static function restrictListQuery($query, string|array|null $permittedType = 'product')
    {
        $user = function_exists('auth') ? auth()->user() : null;
        if (! FranchiseDataAccess::isolationApplies($user)) {
            return $query;
        }

        try {
            $table = $query->getModel()?->getTable();
            if ($table && ! Schema::hasColumn($table, 'franchise_id')) {
                return $query;
            }
        } catch (\Throwable) {
            // Schema unavailable (CLI/unit): keep isolation SQL for entitled tenants.
        }

        if (! $user || empty($user->franchise_id)) {
            self::constrainToSharedOwner($query);

            return $query;
        }

        if ($permittedType === null) {
            return $query->where(function ($q) use ($user) {
                $q->whereNull('franchise_id')
                    ->orWhere('franchise_id', 0)
                    ->orWhere('franchise_id', $user->franchise_id);
            });
        }

        if (! self::restrictsToGrantedProductsOnly($user)) {
            return $query->where(function ($q) use ($user) {
                $q->whereNull('franchise_id')
                    ->orWhere('franchise_id', 0)
                    ->orWhere('franchise_id', $user->franchise_id);
            });
        }

        $types = self::expandPermittedTypes($permittedType);

        return $query->where(function ($q) use ($user, $types) {
            $q->whereIn('id', function ($sub) use ($user, $types) {
                $sub->select('permitted_id')
                    ->from('franchise_product_permissions')
                    ->where('franchise_id', $user->franchise_id)
                    ->whereIn('permitted_type', $types);
            })
                ->orWhere('franchise_id', $user->franchise_id);
        });
    }

    /**
     * Uniqueness collision mode for create/update name/SKU checks.
     * HQ path is intentionally unchanged (global table scan).
     */
    public static function uniquenessMode(?object $user = null): string
    {
        // Distinguish omitted arg (resolve auth) from explicit null (HQ / guest).
        if (func_num_args() === 0) {
            $user = function_exists('auth') ? auth()->user() : null;
        }

        if (! $user || empty($user->franchise_id)) {
            return self::UNIQUENESS_HQ_GLOBAL;
        }

        return self::restrictsToGrantedProductsOnly($user)
            ? self::UNIQUENESS_FRANCHISEE_REQUEST
            : self::UNIQUENESS_FRANCHISEE_ABSOLUTE;
    }

    /**
     * Pure collision decision for unit tests / services (no DB).
     *
     * @param  array{id?:int|null, franchise_id?:int|null}  $existing
     * @param  list<int|string>  $grantedProductIds  ids from franchise_product_permissions (request mode)
     */
    public static function existingRowCollidesForUser(
        ?object $user,
        array $existing,
        array $grantedProductIds = []
    ): bool {
        $mode = self::uniquenessMode($user);

        if ($mode === self::UNIQUENESS_HQ_GLOBAL) {
            return true;
        }

        $franchiseId = (int) $user->franchise_id;
        $existingFranchiseId = array_key_exists('franchise_id', $existing)
            ? $existing['franchise_id']
            : null;
        $existingId = isset($existing['id']) ? (int) $existing['id'] : 0;

        if ($existingFranchiseId !== null && (int) $existingFranchiseId === $franchiseId) {
            return true;
        }

        if ($mode === self::UNIQUENESS_FRANCHISEE_ABSOLUTE) {
            return $existingFranchiseId === null;
        }

        // request: only granted catalog rows (typically HQ) count besides own.
        if ($existingId <= 0) {
            return false;
        }

        $granted = array_map('intval', $grantedProductIds);

        return in_array($existingId, $granted, true);
    }

    /**
     * Narrow a product uniqueness query for franchisees.
     * HQ users: no-op (keeps legacy whole-table uniqueness).
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query
     * @param  string|null  $permittedType  e.g. product / ingredint / modifier (filters grants in request mode)
     */
    public static function constrainProductUniquenessQuery($query, ?object $user = null, ?string $permittedType = null): void
    {
        if (func_num_args() < 2) {
            $user = function_exists('auth') ? auth()->user() : null;
        }
        $mode = self::uniquenessMode($user);

        if ($mode === self::UNIQUENESS_HQ_GLOBAL) {
            return;
        }

        $franchiseId = (int) $user->franchise_id;

        $query->where(function ($scope) use ($mode, $franchiseId, $permittedType) {
            $scope->where('franchise_id', $franchiseId);

            if ($mode === self::UNIQUENESS_FRANCHISEE_ABSOLUTE) {
                $scope->orWhereNull('franchise_id');

                return;
            }

            $grantQuery = DB::table('franchise_product_permissions')
                ->where('franchise_id', $franchiseId);

            if ($permittedType !== null && $permittedType !== '') {
                $grantQuery->whereIn('permitted_type', self::expandPermittedTypes($permittedType));
            }

            $grantedIds = $grantQuery->pluck('permitted_id');
            if ($grantedIds->isNotEmpty()) {
                $scope->orWhereIn('id', $grantedIds);
            }
        });
    }

    /**
     * Narrow category/subcategory uniqueness for franchisees.
     * HQ: no-op. Absolute franchisee: own + shared HQ. Request: own only
     * (categories are not granted via franchise_product_permissions).
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query
     */
    public static function constrainOwnedCatalogUniquenessQuery($query, ?object $user = null): void
    {
        if (func_num_args() < 2) {
            $user = function_exists('auth') ? auth()->user() : null;
        }
        $mode = self::uniquenessMode($user);

        if ($mode === self::UNIQUENESS_HQ_GLOBAL) {
            return;
        }

        $franchiseId = (int) $user->franchise_id;

        $query->where(function ($scope) use ($mode, $franchiseId) {
            $scope->where('franchise_id', $franchiseId);

            if ($mode === self::UNIQUENESS_FRANCHISEE_ABSOLUTE) {
                $scope->orWhereNull('franchise_id');
            }
        });
    }
}
