<?php

namespace Modules\Franchise\Services;

use Modules\Franchise\Models\FranchiseCompanies;
use Modules\General\Support\SystemNotify;
use Modules\Product\Models\Product;

/**
 * Navbar bell alert when a franchisee submits a product for HQ approval.
 */
final class FranchiseProductApprovalNotifier
{
    public static function notifyPendingProduct(Product $product): void
    {
        if (($product->status ?? '') !== 'pending' || empty($product->franchise_id)) {
            return;
        }

        $franchiseId = (int) $product->franchise_id;
        $franchise = FranchiseCompanies::query()->find($franchiseId);
        $localeAr = app()->getLocale() === 'ar';

        $franchiseName = $franchise
            ? (string) ($localeAr ? ($franchise->name_ar ?: $franchise->name_en) : ($franchise->name_en ?: $franchise->name_ar))
            : (string) $franchiseId;

        $productName = (string) ($localeAr
            ? ($product->name_ar ?: $product->name_en)
            : ($product->name_en ?: $product->name_ar));

        $actionUrl = route('franchise.products.index', [
            'franchise_id' => $franchiseId,
            'tab' => 'approvals',
        ]);

        SystemNotify::send(
            'franchise_product_pending',
            [
                'product_name' => $productName,
                'franchise_name' => $franchiseName,
            ],
            $actionUrl,
            auth()->id() ? (int) auth()->id() : null,
            [
                'product_id' => (int) $product->id,
                'franchise_id' => $franchiseId,
            ]
        );
    }

    public static function approvalDeepLink(int $franchiseId): string
    {
        return route('franchise.products.index', [
            'franchise_id' => $franchiseId,
            'tab' => 'approvals',
        ]);
    }
}
