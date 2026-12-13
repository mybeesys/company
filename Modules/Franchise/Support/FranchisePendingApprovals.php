<?php

namespace Modules\Franchise\Support;

use Modules\Product\Models\Product;
use Throwable;

/**
 * Pending franchisee product-approval requests (grantor inbox).
 */
final class FranchisePendingApprovals
{
    /** @var array<int, int>|null */
    private static ?array $byFranchise = null;

    /**
     * @return array<int, int> franchise_id => pending count
     */
    public static function countsByFranchise(?object $user = null): array
    {
        if (self::$byFranchise !== null) {
            return self::$byFranchise;
        }

        if (FranchiseDataAccess::isFranchisee($user)) {
            return self::$byFranchise = [];
        }

        try {
            $rows = Product::query()
                ->where('status', 'pending')
                ->whereNotNull('franchise_id')
                ->where('franchise_id', '>', 0)
                ->selectRaw('franchise_id, COUNT(*) as c')
                ->groupBy('franchise_id')
                ->pluck('c', 'franchise_id');

            $out = [];
            foreach ($rows as $id => $count) {
                $out[(int) $id] = (int) $count;
            }

            return self::$byFranchise = $out;
        } catch (Throwable) {
            return self::$byFranchise = [];
        }
    }

    public static function total(?object $user = null): int
    {
        return (int) array_sum(self::countsByFranchise($user));
    }

    public static function forCompany(int $franchiseId, ?object $user = null): int
    {
        return self::countsByFranchise($user)[$franchiseId] ?? 0;
    }

    public static function forgetMemo(): void
    {
        self::$byFranchise = null;
    }
}
