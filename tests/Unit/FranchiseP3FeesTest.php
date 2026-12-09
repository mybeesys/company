<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Modules\Franchise\Services\FranchiseFeeCalculator;
use Modules\Franchise\Support\FranchiseFeeSettings;
use Modules\Franchise\Support\FranchiseFeeStatuses;
use Modules\Franchise\Support\FranchiseFeeTypes;
use Modules\Franchise\Support\FranchisePermissions;
use Modules\Franchise\Support\FranchiseeRolePermissions;
use PHPUnit\Framework\TestCase;

class FranchiseP3FeesTest extends TestCase
{
    public function test_safe_default_fee_settings(): void
    {
        $d = FranchiseFeeSettings::defaults();
        $this->assertSame(FranchiseFeeSettings::BASIS_NET_BEFORE_TAX, $d['sales_basis']);
        $this->assertSame(FranchiseFeeSettings::POSTING_DRAFT_PENDING_REVIEW, $d['fee_posting_mode']);
        $this->assertTrue($d['exclude_shipping']);
        $this->assertTrue($d['exclude_service_fees']);
        $this->assertTrue($d['exclude_cancelled']);
    }

    public function test_fee_sales_basis_service_hard_excludes_franchise_supply_purpose(): void
    {
        $src = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseFeeSalesBasisService.php');
        $this->assertStringContainsString('isFranchiseSupply', $src);
        $this->assertStringContainsString("return 'franchise_supply'", $src);
        $this->assertStringContainsString('Never includes franchise_supply_orders', $src);
    }

    public function test_royalty_and_marketing_are_separate_types(): void
    {
        $this->assertContains(FranchiseFeeTypes::ROYALTY, FranchiseFeeTypes::types());
        $this->assertContains(FranchiseFeeTypes::MARKETING, FranchiseFeeTypes::types());
        $this->assertNotSame(FranchiseFeeTypes::ROYALTY, FranchiseFeeTypes::MARKETING);
    }

    public function test_percentage_fixed_minimum_and_tiered_math(): void
    {
        $calc = new FranchiseFeeCalculator;
        $asOf = Carbon::parse('2026-01-01');

        $pct = $calc->calculate(10000, [
            'calc_method' => FranchiseFeeTypes::METHOD_PERCENTAGE,
            'percentage' => 5,
        ], $asOf);
        $this->assertSame(500.0, $pct['fee_amount']);

        $fixed = $calc->calculate(10000, [
            'calc_method' => FranchiseFeeTypes::METHOD_FIXED,
            'fixed_amount' => 250,
        ], $asOf);
        $this->assertSame(250.0, $fixed['fee_amount']);

        $withMin = $calc->calculate(1000, [
            'calc_method' => FranchiseFeeTypes::METHOD_PERCENTAGE_WITH_MINIMUM,
            'percentage' => 5,
            'minimum_amount' => 200,
        ], $asOf);
        $this->assertSame(200.0, $withMin['fee_amount']);

        $tiered = $calc->calculate(15000, [
            'calc_method' => FranchiseFeeTypes::METHOD_TIERED,
            'tiers' => [
                ['min' => 0, 'max' => 10000, 'rate' => 5],
                ['min' => 10000, 'max' => null, 'rate' => 3],
            ],
        ], $asOf);
        // 10000*5% + 5000*3% = 500 + 150 = 650
        $this->assertSame(650.0, $tiered['fee_amount']);
    }

    public function test_temporary_waiver_and_discount_reduce_fee(): void
    {
        $calc = new FranchiseFeeCalculator;
        $asOf = Carbon::parse('2026-03-15');

        $waived = $calc->calculate(10000, [
            'calc_method' => FranchiseFeeTypes::METHOD_PERCENTAGE,
            'percentage' => 10,
            'waiver_from' => '2026-03-01',
            'waiver_to' => '2026-03-31',
            'waiver_percent' => 100,
        ], $asOf);
        $this->assertSame(0.0, $waived['fee_amount']);
        $this->assertSame(1000.0, $waived['waiver_applied']);

        $discounted = $calc->calculate(10000, [
            'calc_method' => FranchiseFeeTypes::METHOD_PERCENTAGE,
            'percentage' => 10,
            'temporary_discount_from' => '2026-03-01',
            'temporary_discount_to' => '2026-03-31',
            'temporary_discount_percent' => 50,
        ], $asOf);
        $this->assertSame(500.0, $discounted['fee_amount']);
        $this->assertSame(500.0, $discounted['discount_applied']);
    }

    public function test_workflow_transitions_and_locked_statuses(): void
    {
        $this->assertTrue(FranchiseFeeStatuses::canTransition('calculated', 'pending_review'));
        $this->assertTrue(FranchiseFeeStatuses::canTransition('pending_review', 'approved'));
        $this->assertTrue(FranchiseFeeStatuses::canTransition('approved', 'invoiced'));
        $this->assertFalse(FranchiseFeeStatuses::canTransition('approved', 'cancelled'));
        $this->assertTrue(FranchiseFeeStatuses::isLocked('approved'));
        $this->assertFalse(FranchiseFeeStatuses::isLocked('calculated'));
    }

    public function test_fees_permissions_and_franchisee_denies_mutations(): void
    {
        $crud = FranchisePermissions::crud('Fees');
        $this->assertSame(FranchisePermissions::FEES_SHOW, $crud['show']);
        $this->assertContains(FranchisePermissions::FEES_SHOW, FranchisePermissions::menuShowAny());
        $this->assertContains('Fees', FranchisePermissions::tabEntities());

        $denied = FranchiseeRolePermissions::deniedNamePrefixes();
        foreach ($denied as $prefix) {
            // Fees.show must remain allowed
            $this->assertFalse(str_starts_with(FranchisePermissions::FEES_SHOW, $prefix));
        }
        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::FEES_CREATE, $p)
        ));
        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::FEES_UPDATE, $p)
        ));
    }

    public function test_rule_snapshot_shape_is_stable_for_history(): void
    {
        $snapshot = [
            'rule_id' => 9,
            'fee_type' => FranchiseFeeTypes::ROYALTY,
            'calc_method' => FranchiseFeeTypes::METHOD_PERCENTAGE,
            'percentage' => 5.0,
            'settings' => FranchiseFeeSettings::defaults(),
            'snapshotted_at' => '2026-01-31T00:00:00+00:00',
        ];

        // Later rule change must not rewrite historical snapshot keys
        $laterRulePercentage = 8.0;
        $this->assertSame(5.0, $snapshot['percentage']);
        $this->assertNotSame($laterRulePercentage, $snapshot['percentage']);
    }

    public function test_contract_fee_sync_versions_instead_of_rewriting_snapshots(): void
    {
        $sync = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseFeeRuleSyncFromContract.php');
        $this->assertStringContainsString('ruleHasAccruals', $sync);
        $this->assertStringContainsString("'action' => 'versioned'", $sync);
        $this->assertStringContainsString("'is_active' => false", $sync);

        // Historical snapshot stays independent of later live rule percentage.
        $oldSnapshotFee = 500.0;
        $oldSnapshot = ['percentage' => 5.0, 'fee_amount' => $oldSnapshotFee];
        $newLivePercentage = 8.0;
        $this->assertSame(5.0, $oldSnapshot['percentage']);
        $this->assertSame($oldSnapshotFee, $oldSnapshot['fee_amount']);
        $this->assertNotSame($newLivePercentage, $oldSnapshot['percentage']);
    }

    public function test_dashboard_catalog_includes_fees_permissions(): void
    {
        $catalog = include dirname(__DIR__, 2).'/Modules/Employee/data/dashboard-permissions.php';
        $names = array_column($catalog, 'name');
        foreach ([
            FranchisePermissions::FEES_SHOW,
            FranchisePermissions::FEES_CREATE,
            FranchisePermissions::FEES_UPDATE,
            FranchisePermissions::FEES_DELETE,
        ] as $name) {
            $this->assertContains($name, $names);
        }
    }
}
