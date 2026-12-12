<?php

namespace Modules\Franchise\Support;

use Illuminate\Database\Eloquent\Builder;
use Modules\Establishment\Models\Establishment;

/**
 * Backend data isolation for franchisee users (franchise_id set).
 * HQ users (no franchise_id) are unconstrained — preserves current My Bee behaviour.
 */
final class FranchiseDataAccess
{
    /** @var array<string, bool> */
    private static array $isolationMemo = [];

    /**
     * Whether franchise catalog/establishment isolation should run.
     * Franchisee employees always isolate. Grantor HQ isolates only when the
     * tenant is entitled to the franchise module. A normal restaurant without
     * a franchise subscription must see the full catalog unchanged.
     */
    public static function isolationApplies(?object $user = null): bool
    {
        $user = $user ?? (function_exists('auth') ? auth()->user() : null);
        if ($user && ! empty($user->franchise_id)) {
            return true;
        }

        $companyId = 0;
        try {
            if (function_exists('get_company_id')) {
                $companyId = (int) (get_company_id() ?: 0);
            }
        } catch (\Throwable) {
            $companyId = 0;
        }

        $memoKey = 'c'.$companyId;
        if (array_key_exists($memoKey, self::$isolationMemo)) {
            return self::$isolationMemo[$memoKey];
        }

        try {
            self::$isolationMemo[$memoKey] = function_exists('tenant_entitled')
                && tenant_entitled('franchise');
        } catch (\Throwable) {
            self::$isolationMemo[$memoKey] = false;
        }

        return self::$isolationMemo[$memoKey];
    }

    public static function forgetIsolationMemo(): void
    {
        self::$isolationMemo = [];
    }

    /**
     * null = no franchise constraint (HQ / guest contexts without franchise).
     * When called with an explicit user that has franchise_id but outside HTTP/DB
     * (unit tests), returns an empty list rather than querying establishments.
     *
     * @return list<int>|null
     */
    public static function allowedEstablishmentIds(?object $user = null): ?array
    {
        $user = $user ?? auth()->user();
        if (! $user || empty($user->franchise_id)) {
            return null;
        }

        if (! app()->bound('db') || ! class_exists(Establishment::class)) {
            return [];
        }

        try {
            return Establishment::withoutGlobalScope('excludeFranchise')
                ->where('franchise_id', (int) $user->franchise_id)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function isFranchisee(?object $user = null): bool
    {
        $user = $user ?? auth()->user();

        return (bool) ($user && ! empty($user->franchise_id));
    }

    /**
     * Apply establishment_id isolation for franchisee queries.
     * No-op for HQ.
     *
     * @param  Builder|\Illuminate\Database\Query\Builder  $query
     */
    public static function constrainEstablishmentColumn($query, string $column = 'establishment_id', ?object $user = null): void
    {
        $ids = self::allowedEstablishmentIds($user);
        if ($ids === null) {
            return;
        }

        if ($ids === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->whereIn($column, $ids);
    }

    /**
     * Limit franchise_companies (or any company-id column) to the caller's franchise.
     * No-op for HQ.
     *
     * @param  Builder|\Illuminate\Database\Query\Builder  $query
     */
    public static function constrainCompanyColumn($query, string $column = 'id', ?object $user = null): void
    {
        $user = $user ?? auth()->user();
        if (! self::isFranchisee($user)) {
            return;
        }

        $query->where($column, (int) $user->franchise_id);
    }

    public static function canAccessEstablishment(int $establishmentId, ?object $user = null): bool
    {
        $ids = self::allowedEstablishmentIds($user);
        if ($ids === null) {
            return true;
        }

        return in_array($establishmentId, $ids, true);
    }

    public static function assertCanAccessEstablishment(?int $establishmentId, ?object $user = null): void
    {
        if ($establishmentId === null || $establishmentId <= 0) {
            if (self::isFranchisee($user)) {
                abort(403, __('franchise::lang.franchise_establishment_forbidden'));
            }

            return;
        }

        if (! self::canAccessEstablishment($establishmentId, $user)) {
            abort(403, __('franchise::lang.franchise_establishment_forbidden'));
        }
    }

    public static function canAccessCompany(int $companyId, ?object $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (! self::isFranchisee($user)) {
            return true;
        }

        return $companyId > 0 && (int) $user->franchise_id === $companyId;
    }

    public static function assertCanAccessCompany(int $companyId, ?object $user = null): void
    {
        if (! self::canAccessCompany($companyId, $user)) {
            abort(403, __('franchise::lang.franchise_company_forbidden'));
        }
    }

    /**
     * Whether a franchise branch (is_franchise / franchise_id) is in the caller's scope.
     * HQ may access any franchise branch. Franchisee only their own company branches.
     */
    public static function canAccessFranchiseBranch(?int $branchFranchiseId, ?object $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (! self::isFranchisee($user)) {
            return true;
        }

        return $branchFranchiseId !== null
            && (int) $branchFranchiseId === (int) $user->franchise_id;
    }

    public static function assertCanAccessFranchiseBranch(Establishment|int $branch, ?object $user = null): void
    {
        if ($branch instanceof Establishment) {
            $franchiseId = isset($branch->franchise_id) ? (int) $branch->franchise_id : null;
            if ($franchiseId === 0) {
                $franchiseId = null;
            }
        } else {
            $row = Establishment::withoutGlobalScope('excludeFranchise')->find((int) $branch);
            if (! $row) {
                abort(404);
            }
            $franchiseId = $row->franchise_id !== null ? (int) $row->franchise_id : null;
            $branch = $row;
        }

        if (! self::canAccessFranchiseBranch($franchiseId, $user)) {
            abort(403, __('franchise::lang.franchise_establishment_forbidden'));
        }

        // Franchisee paths must never touch HQ establishments via hub endpoints.
        if (self::isFranchisee($user) && (int) ($branch->is_franchise ?? 0) !== 1) {
            abort(403, __('franchise::lang.franchise_establishment_forbidden'));
        }
    }

    /**
     * Grantor-only gate (HQ users without franchise_id).
     */
    public static function assertGrantor(?object $user = null, ?string $messageKey = null): void
    {
        if (self::isFranchisee($user)) {
            abort(403, __($messageKey ?? 'franchise::lang.fee_grantor_only'));
        }
    }

    /**
     * Sanitize establishment IDs for raw report/query-builder joins (bypass Eloquent scopes).
     * HQ: null = no filter when request empty; otherwise requested IDs.
     * Franchisee: always restricted to allowed establishments (empty request → all own).
     *
     * @param  list<int|string>  $requested
     * @return list<int>|null  null means apply no establishment filter (HQ, unfiltered)
     */
    public static function reportEstablishmentIds(array $requested, ?object $user = null): ?array
    {
        $requested = array_values(array_unique(array_filter(array_map('intval', $requested))));
        $allowed = self::allowedEstablishmentIds($user);

        if ($allowed === null) {
            return $requested === [] ? null : $requested;
        }

        if ($requested === []) {
            return $allowed;
        }

        return array_values(array_intersect($requested, $allowed));
    }

    /**
     * Apply reportEstablishmentIds() onto a query builder column.
     *
     * @param  Builder|\Illuminate\Database\Query\Builder  $query
     */
    public static function applyReportEstablishmentFilter($query, array $requested, string $column = 't.establishment_id', ?object $user = null): void
    {
        $ids = self::reportEstablishmentIds($requested, $user);
        if ($ids === null) {
            return;
        }

        if ($ids === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->whereIn($column, $ids);
    }
}
