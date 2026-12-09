<?php

namespace Modules\Franchise\Services;

use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Models\FranchiseSupplyOrder;
use Modules\General\Support\SystemNotify;

/**
 * Navbar bell alerts for franchise supply status changes (HQ / grantor audience).
 */
final class FranchiseSupplyNotifier
{
    public static function notifyStatusChanged(
        FranchiseSupplyOrder $order,
        ?string $fromStatus,
        ?string $toStatus = null
    ): void {
        $toStatus = $toStatus ?? (string) ($order->status ?? '');
        if ($toStatus === '') {
            return;
        }

        // Skip no-op / duplicate same status.
        if ($fromStatus !== null && $fromStatus === $toStatus) {
            return;
        }

        $franchiseId = (int) $order->franchise_company_id;
        $franchise = FranchiseCompanies::query()->find($franchiseId);
        $localeAr = app()->getLocale() === 'ar';

        $franchiseName = $franchise
            ? (string) ($localeAr ? ($franchise->name_ar ?: $franchise->name_en) : ($franchise->name_en ?: $franchise->name_ar))
            : (string) $franchiseId;

        $reference = (string) ($order->reference_no ?: ('#'.$order->id));
        $fromLabel = self::statusLabel($fromStatus);
        $toLabel = self::statusLabel($toStatus);

        SystemNotify::send(
            'franchise_supply_status_changed',
            [
                'reference_no' => $reference,
                'franchise_name' => $franchiseName,
                'from_status' => $fromLabel,
                'to_status' => $toLabel,
            ],
            self::orderDeepLink((int) $order->id),
            auth()->id() ? (int) auth()->id() : null,
            [
                'supply_order_id' => (int) $order->id,
                'franchise_id' => $franchiseId,
                'reference_no' => $reference,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
            ]
        );
    }

    /** @deprecated Use notifyStatusChanged — kept for older call sites/tests. */
    public static function notifySubmitted(FranchiseSupplyOrder $order): void
    {
        self::notifyStatusChanged($order, 'draft', 'submitted');
    }

    public static function orderDeepLink(int $orderId): string
    {
        return route('franchise.supply.index', [
            'order_id' => $orderId,
        ]);
    }

    public static function statusLabel(?string $status): string
    {
        if ($status === null || $status === '') {
            return '—';
        }

        $key = 'franchise::lang.supply_status_'.$status;
        $translated = __($key);

        return $translated !== $key ? (string) $translated : $status;
    }
}
