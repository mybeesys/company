<?php

namespace Tests\Unit;

use Modules\Franchise\Support\FranchisePermissions;
use Modules\Franchise\Support\FranchiseSupplySettings;
use Modules\Franchise\Support\FranchiseSupplyStatuses;
use Modules\Franchise\Support\FranchiseeRolePermissions;
use PHPUnit\Framework\TestCase;

class FranchiseP2SupplyTest extends TestCase
{
    public function test_safe_default_settings(): void
    {
        $defaults = FranchiseSupplySettings::defaults();

        $this->assertSame(
            FranchiseSupplySettings::BILLING_ON_RECEIPT_OR_APPROVAL_DRAFT,
            $defaults['supply_billing_trigger']
        );
        $this->assertTrue($defaults['supply_allow_direct_approval_adjustment']);
        $this->assertFalse($defaults['supply_auto_close_discrepancy']);
        $this->assertFalse($defaults['supply_copy_supplier_cost']);
    }

    public function test_status_transitions_cover_full_cycle(): void
    {
        $this->assertTrue(FranchiseSupplyStatuses::canTransition('draft', 'submitted'));
        $this->assertTrue(FranchiseSupplyStatuses::canTransition('submitted', 'approved'));
        $this->assertTrue(FranchiseSupplyStatuses::canTransition('submitted', 'partially_approved'));
        $this->assertTrue(FranchiseSupplyStatuses::canTransition('approved', 'preparing'));
        $this->assertTrue(FranchiseSupplyStatuses::canTransition('preparing', 'shipped'));
        $this->assertTrue(FranchiseSupplyStatuses::canTransition('shipped', 'partially_received'));
        $this->assertTrue(FranchiseSupplyStatuses::canTransition('shipped', 'received'));
        $this->assertTrue(FranchiseSupplyStatuses::canTransition('received', 'closed'));
        $this->assertFalse(FranchiseSupplyStatuses::canTransition('closed', 'draft'));
        $this->assertFalse(FranchiseSupplyStatuses::canTransition('shipped', 'cancelled'));
    }

    public function test_cancellable_before_shipment_only(): void
    {
        $this->assertContains('draft', FranchiseSupplyStatuses::cancellable());
        $this->assertContains('preparing', FranchiseSupplyStatuses::cancellable());
        $this->assertNotContains('shipped', FranchiseSupplyStatuses::cancellable());
        $this->assertNotContains('received', FranchiseSupplyStatuses::cancellable());
    }

    public function test_supply_permissions_registered(): void
    {
        $crud = FranchisePermissions::crud('Supply');
        $this->assertSame(FranchisePermissions::SUPPLY_SHOW, $crud['show']);
        $this->assertSame(FranchisePermissions::SUPPLY_CREATE, $crud['create']);
        $this->assertSame(FranchisePermissions::SUPPLY_UPDATE, $crud['update']);
        $this->assertSame(FranchisePermissions::SUPPLY_DELETE, $crud['delete']);

        $this->assertContains(FranchisePermissions::SUPPLY_SHOW, FranchisePermissions::menuShowAny());
        $this->assertContains('Supply', FranchisePermissions::tabEntities());
    }

    public function test_franchisee_role_allows_supply_but_denies_hub_admin(): void
    {
        $denied = FranchiseeRolePermissions::deniedNamePrefixes();

        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::COMPANIES_DELETE, $p)
        ));
        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::PRODUCTS_UPDATE, $p)
        ));
        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::ALL_UPDATE, $p)
        ));

        // Supply must NOT be covered by any denied prefix
        foreach ($denied as $prefix) {
            $this->assertFalse(
                str_starts_with(FranchisePermissions::SUPPLY_SHOW, $prefix),
                "Supply should not be denied by prefix [{$prefix}]"
            );
            $this->assertFalse(
                str_starts_with(FranchisePermissions::SUPPLY_CREATE, $prefix),
                "Supply create should not be denied by prefix [{$prefix}]"
            );
        }

        // Fees.show allowed; Fees.create denied for franchisee role
        foreach ($denied as $prefix) {
            $this->assertFalse(str_starts_with(FranchisePermissions::FEES_SHOW, $prefix));
        }
        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::FEES_CREATE, $p)
        ));
    }

    public function test_discrepancy_math(): void
    {
        $requested = 10.0;
        $approved = 8.0;
        $shipped = 7.5;
        $received = 7.0;
        $discrepancy = round($shipped - $received, 4);

        $this->assertSame(0.5, $discrepancy);
        $this->assertLessThan($requested, $approved);
        $this->assertLessThanOrEqual($approved, $shipped + 0.0001);
    }

    public function test_dashboard_catalog_includes_supply_permissions(): void
    {
        $catalog = include dirname(__DIR__, 2).'/Modules/Employee/data/dashboard-permissions.php';
        $names = array_column($catalog, 'name');

        foreach ([
            FranchisePermissions::SUPPLY_SHOW,
            FranchisePermissions::SUPPLY_CREATE,
            FranchisePermissions::SUPPLY_UPDATE,
            FranchisePermissions::SUPPLY_DELETE,
        ] as $name) {
            $this->assertContains($name, $names);
        }
    }
}
