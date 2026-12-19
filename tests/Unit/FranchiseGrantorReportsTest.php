<?php

namespace Tests\Unit;

use Modules\Franchise\Support\FranchisePermissions;
use Modules\Franchise\Support\FranchiseReportCatalog;
use Modules\Franchise\Support\FranchiseeRolePermissions;
use PHPUnit\Framework\TestCase;

class FranchiseGrantorReportsTest extends TestCase
{
    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function test_catalog_exposes_the_eight_grantor_reports(): void
    {
        $keys = FranchiseReportCatalog::keys();
        $this->assertSame([
            'sales',
            'royalty',
            'outstanding-fees',
            'franchisee-performance',
            'branch-comparison',
            'contracts-expiry',
            'sales-growth',
            'profitability',
        ], $keys);
        $this->assertCount(8, FranchiseReportCatalog::all());
        $this->assertFalse(FranchiseReportCatalog::needsPeriod('contracts-expiry'));
        $this->assertFalse(FranchiseReportCatalog::needsPeriod('outstanding-fees'));
        $this->assertTrue(FranchiseReportCatalog::needsPeriod('sales'));
    }

    public function test_routes_controller_and_hub_are_wired(): void
    {
        $routes = file_get_contents($this->repoPath('Modules/Franchise/routes/web.php'));
        $this->assertStringContainsString("prefix('reports')", $routes);
        $this->assertStringContainsString("name('index')", $routes);
        $this->assertStringContainsString('FranchiseReportController', $routes);
        $this->assertStringContainsString('outstanding-fees', $routes);
        $this->assertStringContainsString('franchisee-performance', $routes);
        $this->assertStringContainsString('branch-comparison', $routes);
        $this->assertStringContainsString('contracts-expiry', $routes);
        $this->assertStringContainsString('sales-growth', $routes);
        $this->assertStringContainsString('profitability', $routes);

        $controller = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseReportController.php'));
        $this->assertStringContainsString('assertGrantor', $controller);
        $this->assertStringContainsString("for('Reports', 'show')", $controller);
        $this->assertStringContainsString("for('Reports', 'print')", $controller);

        $hub = file_get_contents($this->repoPath('Modules/Franchise/resources/views/reports/index.blade.php'));
        $this->assertStringContainsString('hover-elevate-up', $hub);
        $this->assertStringContainsString('flex-basis: calc(25% - 24px)', $hub);
        $this->assertStringContainsString('trackFranchiseReportView', $hub);
    }

    public function test_sales_basis_reuses_fee_engine_and_excludes_supply(): void
    {
        $src = file_get_contents($this->repoPath('Modules/Franchise/Services/FranchiseGrantorReportService.php'));
        $this->assertStringContainsString('FranchiseFeeSalesBasisService', $src);
        $this->assertStringContainsString('FranchiseFeeSettings::for', $src);
        $this->assertStringContainsString('salesBasis->collect', $src);
        $this->assertStringContainsString('InventoryCostingService', $src);
        $this->assertStringContainsString("where('status', '!=', FranchiseFeeStatuses::CANCELLED)", $src);
        $this->assertStringContainsString('FranchiseFeeStatuses::PAID', $src);
    }

    public function test_franchisee_role_cannot_hold_grantor_reports(): void
    {
        $this->assertContains('Franchise Companies.Reports.', FranchiseeRolePermissions::deniedNamePrefixes());
        $this->assertContains(FranchisePermissions::REPORTS_SHOW, FranchisePermissions::menuShowAny());
    }

    public function test_report_language_keys_exist(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $lang = include $this->repoPath("Modules/Franchise/resources/lang/{$locale}/lang.php");
            foreach ([
                'reports_title',
                'report_sales',
                'report_royalty',
                'report_outstanding_fees',
                'report_franchisee_performance',
                'report_branch_comparison',
                'report_contracts_expiry',
                'report_sales_growth',
                'report_profitability',
                'report_note_sales_basis',
                'report_note_profitability',
            ] as $key) {
                $this->assertArrayHasKey($key, $lang, "Missing {$key} in {$locale}");
            }
        }

        $arMenu = include $this->repoPath('resources/lang/ar/menuItemLang.php');
        $enMenu = include $this->repoPath('resources/lang/en/menuItemLang.php');
        $this->assertSame('التقارير', $arMenu['franchise_reports']);
        $this->assertSame('Reports', $enMenu['franchise_reports']);
    }
}
