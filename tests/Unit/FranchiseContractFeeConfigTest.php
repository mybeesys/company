<?php

namespace Tests\Unit;

use Modules\Franchise\Support\FranchiseContractFeeConfig;
use Modules\Franchise\Support\FranchiseFeeTypes;
use PHPUnit\Framework\TestCase;

class FranchiseContractFeeConfigTest extends TestCase
{
    public function test_normalize_parses_enabled_types_and_overrides(): void
    {
        $out = FranchiseContractFeeConfig::normalize([
            'royalty' => [
                'enabled' => ['0', '1'],
                'calc_method' => 'percentage_with_minimum',
                'percentage' => '5.5',
                'minimum_amount' => '100',
                'scope' => 'franchisee_aggregate',
                'sales_basis' => 'net_before_tax_after_discounts_returns',
                'excluded_product_ids' => '10, 20, 10',
            ],
            'marketing' => [
                'enabled' => '0',
                'calc_method' => 'fixed',
                'fixed_amount' => '250',
            ],
            'unknown' => ['enabled' => 1],
        ]);

        $this->assertArrayHasKey(FranchiseFeeTypes::ROYALTY, $out);
        $this->assertArrayHasKey(FranchiseFeeTypes::MARKETING, $out);
        $this->assertArrayNotHasKey('unknown', $out);

        $this->assertTrue($out['royalty']['enabled']);
        $this->assertSame(FranchiseFeeTypes::METHOD_PERCENTAGE_WITH_MINIMUM, $out['royalty']['calc_method']);
        $this->assertSame(5.5, $out['royalty']['percentage']);
        $this->assertSame(100.0, $out['royalty']['minimum_amount']);
        $this->assertSame(FranchiseFeeTypes::SCOPE_FRANCHISEE_AGGREGATE, $out['royalty']['scope']);
        $this->assertSame([10, 20], $out['royalty']['sales_basis_overrides']['excluded_product_ids']);
        $this->assertFalse($out['marketing']['enabled']);
        $this->assertSame(250.0, $out['marketing']['fixed_amount']);
    }

    public function test_material_terms_equality_and_legacy_reality_fees(): void
    {
        $a = [
            'calc_method' => 'percentage',
            'percentage' => 5.0,
            'fixed_amount' => null,
            'minimum_amount' => null,
            'tiers' => null,
            'scope' => 'per_establishment',
            'sales_basis_overrides' => null,
            'is_active' => true,
            'effective_from' => '2026-01-01',
            'effective_to' => '2026-12-31',
        ];
        $b = $a;
        $this->assertTrue(FranchiseContractFeeConfig::materialTermsEqual($a, $b));

        $b['percentage'] = 8.0;
        $this->assertFalse(FranchiseContractFeeConfig::materialTermsEqual($a, $b));

        $legacy = FranchiseContractFeeConfig::legacyRealityFeesFrom([
            'royalty' => [
                'enabled' => true,
                'calc_method' => 'percentage',
                'percentage' => 7.25,
            ],
        ]);
        $this->assertSame(7.25, $legacy);
        $this->assertNull(FranchiseContractFeeConfig::legacyRealityFeesFrom([
            'royalty' => ['enabled' => false, 'calc_method' => 'percentage', 'percentage' => 7],
        ]));
    }

    public function test_snapshot_immutability_contract_is_documented_in_sync_service(): void
    {
        $src = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseFeeRuleSyncFromContract.php');
        $this->assertStringContainsString('Never mutates past accruals / rule_snapshot / fee_amount', $src);
        $this->assertStringContainsString('ruleHasAccruals', $src);
        $this->assertStringContainsString("'action' => 'versioned'", $src);
        $this->assertStringNotContainsString('rule_snapshot =>', $src);
        $this->assertStringNotContainsString("'rule_snapshot'", $src);

        $controller = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Http/Controllers/FranchiseContractController.php');
        $this->assertStringContainsString('FranchiseFeeRuleSyncFromContract', $controller);
        $this->assertStringContainsString('FranchiseContractFeeConfig::normalize', $controller);
        $this->assertStringContainsString('alignEffectiveTo', $controller);

        $form = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/resources/views/contracts/form.blade.php');
        $this->assertStringContainsString('contract-fee-fields', $form);
        $this->assertStringContainsString('franchise_contract_form', $form);
        $this->assertStringContainsString('contract_basics_section', $form);

        $feeScripts = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/resources/views/contracts/partials/fee-scripts.blade.php');
        $this->assertStringContainsString('fillContractFees', $feeScripts);
        $this->assertStringContainsString('FranchiseContractFees', $feeScripts);

        $partial = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/resources/views/companies/partials/contract-fee-fields.blade.php');
        $this->assertStringContainsString('fee_type_royalty', $partial);
        $this->assertStringContainsString('fee_type_marketing', $partial);
        $this->assertStringContainsString('fees[{{ $type }}][enabled]', $partial);
        $this->assertStringContainsString('fee-method-pill', $partial);
        $this->assertStringContainsString('fee-live-preview', $partial);
        $this->assertStringContainsString('fee-tiers-rows', $partial);

        $show = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/resources/views/companies/show.blade.php');
        $this->assertStringContainsString('franchise-company-show', $show);
        $this->assertStringContainsString('fc-fee-chip', $show);
        $this->assertStringContainsString('franchise.contracts.create', $show);
        $this->assertStringContainsString('franchise.contracts.edit', $show);
        $this->assertStringNotContainsString('kt_modal_add_contract', $show);
        $this->assertStringContainsString('contracts.feeRules', file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Http/Controllers/FranchiseCompanyController.php'));

        $controller = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Http/Controllers/FranchiseContractController.php');
        $this->assertStringContainsString('function create', $controller);
        $this->assertStringContainsString("view('franchise::contracts.form'", $controller);
    }

    public function test_lang_covers_contract_fee_ui(): void
    {
        $ar = include dirname(__DIR__, 2).'/Modules/Franchise/resources/lang/ar/lang.php';
        $en = include dirname(__DIR__, 2).'/Modules/Franchise/resources/lang/en/lang.php';
        foreach ([
            'contract_fees_section',
            'fee_type_royalty',
            'fee_type_marketing',
            'contract_fee_enabled',
            'contract_fee_percentage_required',
            'reality_fees_legacy_hint',
            'contract_form_page_hint',
            'contract_basics_section',
            'contract_optional_section',
            'contract_fees_page_hint',
        ] as $key) {
            $this->assertArrayHasKey($key, $ar);
            $this->assertArrayHasKey($key, $en);
            $this->assertNotSame('', $ar[$key]);
        }
    }
}
