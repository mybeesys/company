<?php

namespace Modules\Franchise\Support;

use Modules\Franchise\Models\FranchiseSupplySetting;

/**
 * Configurable supply policies with safe defaults (never auto-post final invoices / silent close).
 */
final class FranchiseSupplySettings
{
    public const BILLING_ON_RECEIPT_OR_APPROVAL_DRAFT = 'on_receipt_or_approval_draft';

    public const BILLING_ON_SHIPMENT = 'on_shipment';

    public const BILLING_ON_RECEIPT = 'on_receipt';

    /**
     * @return array{
     *   supply_billing_trigger: string,
     *   supply_allow_direct_approval_adjustment: bool,
     *   supply_auto_close_discrepancy: bool,
     *   supply_copy_supplier_cost: bool
     * }
     */
    public static function defaults(): array
    {
        return [
            'supply_billing_trigger' => self::BILLING_ON_RECEIPT_OR_APPROVAL_DRAFT,
            'supply_allow_direct_approval_adjustment' => true,
            'supply_auto_close_discrepancy' => false,
            'supply_copy_supplier_cost' => false,
        ];
    }

    /**
     * Resolve effective settings: franchise override → system row → hard defaults.
     *
     * @return array{
     *   supply_billing_trigger: string,
     *   supply_allow_direct_approval_adjustment: bool,
     *   supply_auto_close_discrepancy: bool,
     *   supply_copy_supplier_cost: bool
     * }
     */
    public static function for(?int $franchiseCompanyId = null): array
    {
        $defaults = self::defaults();

        try {
            if ($franchiseCompanyId) {
                $override = FranchiseSupplySetting::query()
                    ->where('franchise_company_id', $franchiseCompanyId)
                    ->first();
                if ($override) {
                    return self::normalize($override->toArray(), $defaults);
                }
            }

            $system = FranchiseSupplySetting::query()
                ->whereNull('franchise_company_id')
                ->first();
            if ($system) {
                return self::normalize($system->toArray(), $defaults);
            }
        } catch (\Throwable) {
            // Table may not exist yet in unit tests.
        }

        return $defaults;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $defaults
     * @return array{
     *   supply_billing_trigger: string,
     *   supply_allow_direct_approval_adjustment: bool,
     *   supply_auto_close_discrepancy: bool,
     *   supply_copy_supplier_cost: bool
     * }
     */
    private static function normalize(array $row, array $defaults): array
    {
        $trigger = (string) ($row['supply_billing_trigger'] ?? $defaults['supply_billing_trigger']);
        if (! in_array($trigger, [
            self::BILLING_ON_RECEIPT_OR_APPROVAL_DRAFT,
            self::BILLING_ON_SHIPMENT,
            self::BILLING_ON_RECEIPT,
        ], true)) {
            $trigger = $defaults['supply_billing_trigger'];
        }

        return [
            'supply_billing_trigger' => $trigger,
            'supply_allow_direct_approval_adjustment' => (bool) ($row['supply_allow_direct_approval_adjustment'] ?? $defaults['supply_allow_direct_approval_adjustment']),
            'supply_auto_close_discrepancy' => (bool) ($row['supply_auto_close_discrepancy'] ?? $defaults['supply_auto_close_discrepancy']),
            'supply_copy_supplier_cost' => (bool) ($row['supply_copy_supplier_cost'] ?? $defaults['supply_copy_supplier_cost']),
        ];
    }
}
