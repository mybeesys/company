<?php

namespace Modules\Franchise\Support;

use Modules\Franchise\Models\FranchiseFeeSetting;

final class FranchiseFeeSettings
{
    public const BASIS_NET_BEFORE_TAX = 'net_before_tax_after_discounts_returns';

    public const POSTING_DRAFT_PENDING_REVIEW = 'draft_pending_review';

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'sales_basis' => self::BASIS_NET_BEFORE_TAX,
            'fee_posting_mode' => self::POSTING_DRAFT_PENDING_REVIEW,
            'exclude_shipping' => true,
            'exclude_tips' => true,
            'exclude_cancelled' => true,
            'exclude_service_fees' => true,
            'exclude_internal_consumption' => true,
            'excluded_channels' => [],
            'excluded_product_ids' => [],
            'grantor_royalty_income_account_id' => null,
            'grantor_marketing_fund_account_id' => null,
            'franchisee_royalty_expense_account_id' => null,
            'franchisee_marketing_expense_account_id' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function for(?int $franchiseCompanyId = null): array
    {
        $defaults = self::defaults();

        try {
            if ($franchiseCompanyId) {
                $row = FranchiseFeeSetting::query()
                    ->where('franchise_company_id', $franchiseCompanyId)
                    ->first();
                if ($row) {
                    return self::normalize($row->toArray(), $defaults);
                }
            }

            $system = FranchiseFeeSetting::query()->whereNull('franchise_company_id')->first();
            if ($system) {
                return self::normalize($system->toArray(), $defaults);
            }
        } catch (\Throwable) {
            //
        }

        return $defaults;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private static function normalize(array $row, array $defaults): array
    {
        $out = $defaults;
        foreach ($defaults as $key => $default) {
            if (! array_key_exists($key, $row) || $row[$key] === null) {
                continue;
            }
            $out[$key] = is_bool($default) ? (bool) $row[$key] : $row[$key];
        }

        return $out;
    }
}
