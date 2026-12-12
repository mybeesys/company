<?php

namespace Tests\Unit;

use Modules\Franchise\Support\FranchiseDataAccess;
use PHPUnit\Framework\TestCase;

class FranchiseIsolationHardeningTest extends TestCase
{
    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    private function franchisee(int $franchiseId = 11): object
    {
        return new class($franchiseId)
        {
            public $franchise_id;

            public function __construct(int $franchiseId)
            {
                $this->franchise_id = $franchiseId;
            }
        };
    }

    private function hqUser(): object
    {
        return new class
        {
            public $franchise_id = null;
        };
    }

    public function test_hq_can_access_any_company_and_branch(): void
    {
        $hq = $this->hqUser();

        $this->assertTrue(FranchiseDataAccess::canAccessCompany(99, $hq));
        $this->assertTrue(FranchiseDataAccess::canAccessFranchiseBranch(5, $hq));
        $this->assertTrue(FranchiseDataAccess::canAccessFranchiseBranch(null, $hq));
        $this->assertNull(FranchiseDataAccess::allowedEstablishmentIds($hq));
        $this->assertFalse(FranchiseDataAccess::isFranchisee($hq));
    }

    public function test_franchisee_cannot_access_other_company(): void
    {
        $user = $this->franchisee(11);

        $this->assertTrue(FranchiseDataAccess::canAccessCompany(11, $user));
        $this->assertFalse(FranchiseDataAccess::canAccessCompany(22, $user));
        $this->assertFalse(FranchiseDataAccess::canAccessCompany(0, $user));
    }

    public function test_franchisee_cannot_access_foreign_branch_franchise_id(): void
    {
        $user = $this->franchisee(11);

        $this->assertTrue(FranchiseDataAccess::canAccessFranchiseBranch(11, $user));
        $this->assertFalse(FranchiseDataAccess::canAccessFranchiseBranch(22, $user));
        $this->assertFalse(FranchiseDataAccess::canAccessFranchiseBranch(null, $user));
    }

    public function test_data_access_helpers_are_callable_without_http_kernel(): void
    {
        $this->assertTrue(method_exists(FranchiseDataAccess::class, 'assertCanAccessCompany'));
        $this->assertTrue(method_exists(FranchiseDataAccess::class, 'assertGrantor'));
        $this->assertTrue(method_exists(FranchiseDataAccess::class, 'assertCanAccessFranchiseBranch'));
        $this->assertTrue(method_exists(FranchiseDataAccess::class, 'constrainCompanyColumn'));
    }

    public function test_branch_controller_scopes_and_locks_franchise_id(): void
    {
        $src = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseBranchController.php'));

        $this->assertStringContainsString('constrainCompanyColumn($query, \'franchise_id\')', $src);
        $this->assertStringContainsString('assertCanAccessCompany($franchiseId)', $src);
        $this->assertStringContainsString('assertCanAccessFranchiseBranch($branch)', $src);
        $this->assertStringContainsString('unset($data[\'franchise_id\'], $data[\'is_franchise\'])', $src);
        $this->assertStringContainsString('unite_no', $src);
    }

    public function test_company_controller_scopes_show_and_blocks_franchisee_mutations(): void
    {
        $src = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseCompanyController.php'));

        $this->assertStringContainsString('constrainCompanyColumn($query, \'id\')', $src);
        $this->assertStringContainsString('assertCanAccessCompany((int) $company->id)', $src);
        $this->assertStringContainsString('assertGrantor', $src);
    }

    public function test_fee_and_product_hub_actions_require_grantor(): void
    {
        $fee = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseFeeController.php'));
        $products = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseProductsController.php'));
        $menus = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseCustomMenuController.php'));
        $contracts = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseContractController.php'));

        $this->assertStringContainsString('assertGrantor', $fee);
        $this->assertGreaterThanOrEqual(3, substr_count($fee, 'assertGrantor'));
        $this->assertStringContainsString('assertGrantor', $products);
        $this->assertStringContainsString('assertGrantor', $menus);
        $this->assertStringContainsString('assertGrantor', $contracts);
    }

    public function test_sales_purchases_inventory_assert_establishment_access(): void
    {
        $sell = file_get_contents($this->repoPath('Modules/Sales/Http/Controllers/SellController.php'));
        $api = file_get_contents($this->repoPath('Modules/Sales/Http/Controllers/SellApiController.php'));
        $purchases = file_get_contents($this->repoPath('Modules/Purchases/Http/Controllers/PurchasesController.php'));
        $waste = file_get_contents($this->repoPath('Modules/Inventory/Http/Controllers/WasteController.php'));
        $ops = file_get_contents($this->repoPath('Modules/Inventory/Http/Controllers/InventoryOperationController.php'));
        $util = file_get_contents($this->repoPath('Modules/Inventory/Models/TransactionUtil.php'));
        $prep = file_get_contents($this->repoPath('Modules/Inventory/Http/Controllers/PrepController.php'));
        $po = file_get_contents($this->repoPath('Modules/Purchases/Http/Controllers/PurchasesOrderController.php'));
        $sellReturn = file_get_contents($this->repoPath('Modules/Sales/Http/Controllers/SellReturnController.php'));
        $quotation = file_get_contents($this->repoPath('Modules/Sales/Http/Controllers/QuotationController.php'));
        $report = file_get_contents($this->repoPath('Modules/Report/Http/Controllers/SalesReportController.php'));
        $devices = file_get_contents($this->repoPath('Modules/Establishment/Http/Controllers/Api/EstablishmentController.php'));

        $this->assertStringContainsString('FranchiseDataAccess::assertCanAccessEstablishment', $sell);
        $this->assertStringContainsString('FranchiseDataAccess::assertCanAccessEstablishment', $api);
        $this->assertStringContainsString('FranchiseDataAccess::assertCanAccessEstablishment', $purchases);
        $this->assertStringContainsString('FranchiseDataAccess::assertCanAccessEstablishment', $waste);
        $this->assertStringContainsString('FranchiseDataAccess::assertCanAccessEstablishment', $ops);
        $this->assertStringContainsString('constrainEstablishmentColumn($opsQuery', $ops);
        $this->assertStringContainsString('FranchiseDataAccess::assertCanAccessEstablishment', $util);
        $this->assertStringContainsString('assertCanAccessEstablishment((int) $from)', $prep);
        $this->assertStringContainsString('FranchiseDataAccess::assertCanAccessEstablishment', $po);
        $this->assertStringContainsString('FranchiseDataAccess::assertCanAccessEstablishment', $sellReturn);
        $this->assertStringContainsString('FranchiseDataAccess::assertCanAccessEstablishment', $quotation);
        $this->assertStringContainsString('applyFranchiseSafeBranchFilter', $report);
        $this->assertStringContainsString('FranchiseDataAccess::assertCanAccessEstablishment', $devices);
    }

    public function test_report_establishment_ids_isolate_franchisee_and_keep_hq_open(): void
    {
        $hq = $this->hqUser();
        $this->assertNull(FranchiseDataAccess::reportEstablishmentIds([], $hq));
        $this->assertSame([5, 9], FranchiseDataAccess::reportEstablishmentIds([5, 9], $hq));

        // Without DB, franchisee allowed list is [] — intersection/empty request both stay empty.
        $franchisee = $this->franchisee(11);
        $this->assertSame([], FranchiseDataAccess::reportEstablishmentIds([5, 9], $franchisee));
        $this->assertSame([], FranchiseDataAccess::reportEstablishmentIds([], $franchisee));
    }

    public function test_supply_order_access_still_scopes_franchisee(): void
    {
        $controller = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseSupplyOrderController.php'));
        $service = file_get_contents($this->repoPath('Modules/Franchise/Services/FranchiseSupplyOrderService.php'));

        $this->assertStringContainsString('constrainEstablishmentColumn($query, \'establishment_id\')', $controller);
        $this->assertStringContainsString('authorizeOrderAccess', $controller);
        $this->assertStringContainsString('assertGrantor($actor)', $service);
        $this->assertStringContainsString('assertEstablishmentBelongsToCompany', $service);
    }

    public function test_establishment_global_scope_source_isolates_franchisee(): void
    {
        $src = file_get_contents($this->repoPath('Modules/Establishment/Models/Establishment.php'));

        $this->assertStringContainsString("addGlobalScope('excludeFranchise'", $src);
        $this->assertStringContainsString("where('franchise_id', (int) \$user->franchise_id)", $src);
        $this->assertStringContainsString('isolationApplies', $src);
        $this->assertStringContainsString('whereNull(\'franchise_id\')', $src);
    }

    public function test_transaction_global_scope_uses_franchise_data_access(): void
    {
        $src = file_get_contents($this->repoPath('Modules/General/Models/Transaction.php'));

        $this->assertStringContainsString('franchiseEstablishmentIsolation', $src);
        $this->assertStringContainsString('FranchiseDataAccess::constrainEstablishmentColumn', $src);
    }

    public function test_executive_dashboard_scopes_raw_transaction_queries(): void
    {
        $src = file_get_contents($this->repoPath('Modules/Employee/Services/ExecutiveDashboardService.php'));

        $this->assertStringContainsString('FranchiseDataAccess::reportEstablishmentIds', $src);
        $this->assertStringContainsString('FranchiseDataAccess::applyReportEstablishmentFilter', $src);
        $this->assertStringContainsString('franchise_scoped', $src);
        $this->assertStringContainsString('franchiseUnscopedFinancials', $src);
    }

    public function test_default_central_branch_is_provisioned_on_contract_store(): void
    {
        $contract = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseContractController.php'));
        $provisioner = file_get_contents($this->repoPath('Modules/Franchise/Services/FranchiseDefaultBranchProvisioner.php'));
        $establishmentIndex = file_get_contents($this->repoPath('Modules/Establishment/Http/Controllers/EstablishmentController.php'));

        $this->assertStringContainsString('FranchiseDefaultBranchProvisioner::class)->ensure($franchise)', $contract);
        $this->assertStringContainsString("DEFAULT_NAME_AR = 'الفرع المركزي'", $provisioner);
        $this->assertStringContainsString("'is_franchise' => 1", $provisioner);
        $this->assertStringContainsString('FranchiseDefaultBranchProvisioner::class)->ensure($company)', $establishmentIndex);
    }
}
