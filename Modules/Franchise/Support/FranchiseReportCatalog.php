<?php

namespace Modules\Franchise\Support;

/**
 * Grantor franchise report hub — eight management reports.
 */
final class FranchiseReportCatalog
{
    public const SALES = 'sales';

    public const ROYALTY = 'royalty';

    public const OUTSTANDING_FEES = 'outstanding-fees';

    public const FRANCHISEE_PERFORMANCE = 'franchisee-performance';

    public const BRANCH_COMPARISON = 'branch-comparison';

    public const CONTRACTS_EXPIRY = 'contracts-expiry';

    public const SALES_GROWTH = 'sales-growth';

    public const PROFITABILITY = 'profitability';

    /**
     * @return list<array{key: string, name: string, icon: string, translation: string}>
     */
    public static function all(): array
    {
        return [
            [
                'key' => self::SALES,
                'name' => 'franchise-sales',
                'icon' => 'fas fa-chart-column',
                'translation' => 'franchise::lang.report_sales',
            ],
            [
                'key' => self::ROYALTY,
                'name' => 'franchise-royalty',
                'icon' => 'fas fa-percent',
                'translation' => 'franchise::lang.report_royalty',
            ],
            [
                'key' => self::OUTSTANDING_FEES,
                'name' => 'franchise-outstanding-fees',
                'icon' => 'fas fa-file-invoice-dollar',
                'translation' => 'franchise::lang.report_outstanding_fees',
            ],
            [
                'key' => self::FRANCHISEE_PERFORMANCE,
                'name' => 'franchise-franchisee-performance',
                'icon' => 'fas fa-ranking-star',
                'translation' => 'franchise::lang.report_franchisee_performance',
            ],
            [
                'key' => self::BRANCH_COMPARISON,
                'name' => 'franchise-branch-comparison',
                'icon' => 'fas fa-code-compare',
                'translation' => 'franchise::lang.report_branch_comparison',
            ],
            [
                'key' => self::CONTRACTS_EXPIRY,
                'name' => 'franchise-contracts-expiry',
                'icon' => 'fas fa-calendar-xmark',
                'translation' => 'franchise::lang.report_contracts_expiry',
            ],
            [
                'key' => self::SALES_GROWTH,
                'name' => 'franchise-sales-growth',
                'icon' => 'fas fa-arrow-trend-up',
                'translation' => 'franchise::lang.report_sales_growth',
            ],
            [
                'key' => self::PROFITABILITY,
                'name' => 'franchise-profitability',
                'icon' => 'fas fa-scale-balanced',
                'translation' => 'franchise::lang.report_profitability',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(self::all(), 'key');
    }

    public static function find(string $key): ?array
    {
        foreach (self::all() as $row) {
            if ($row['key'] === $key) {
                return $row;
            }
        }

        return null;
    }

    public static function needsPeriod(string $key): bool
    {
        return $key !== self::CONTRACTS_EXPIRY && $key !== self::OUTSTANDING_FEES;
    }
}
