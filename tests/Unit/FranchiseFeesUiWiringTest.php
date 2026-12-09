<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class FranchiseFeesUiWiringTest extends TestCase
{
    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function test_fees_routes_and_controller_surface(): void
    {
        $routes = file_get_contents($this->repoPath('Modules/Franchise/routes/web.php'));
        foreach ([
            "name('index')",
            "name('accruals.show')",
            "name('rules.store')",
            "name('rules.update')",
            "name('calculate')",
            "name('submit')",
            "name('approve')",
            "name('cancel')",
            "name('adjust')",
        ] as $needle) {
            $this->assertStringContainsString($needle, $routes);
        }

        $controller = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseFeeController.php'));
        foreach ([
            'function index',
            'function showAccrual',
            'function storeRule',
            'function updateRule',
            'function calculate',
            'function submit',
            'function approve',
            'function cancel',
            'function adjust',
            'rule_snapshot',
            'drilldown',
            'companiesForSelect',
            'is_grantor',
        ] as $needle) {
            $this->assertStringContainsString($needle, $controller);
        }
    }

    public function test_fees_page_wires_rules_calculate_accruals_and_idempotency(): void
    {
        $view = file_get_contents($this->repoPath('Modules/Franchise/resources/views/fees/index.blade.php'));
        $scripts = file_get_contents($this->repoPath('Modules/Franchise/resources/views/fees/partials/scripts.blade.php'));

        $this->assertStringContainsString('fees_rules_section', $view);
        $this->assertStringContainsString('fees_rules_readonly_hint', $view);
        $this->assertStringContainsString('fees_calculate_section', $view);
        $this->assertStringContainsString('fees_accruals_section', $view);
        $this->assertStringContainsString('fees_isolation_note', $view);
        $this->assertStringNotContainsString('ff_rule_modal', $view);
        $this->assertStringNotContainsString('ff_add_rule_btn', $view);
        $this->assertStringContainsString('ff_adjust_modal', $view);
        $this->assertStringContainsString('ff_drill_modal', $view);
        $this->assertStringContainsString('fees_rule_used', $view);
        $this->assertStringContainsString('ff_drill_summary', $view);
        $this->assertStringNotContainsString('ff-json', $view);
        $this->assertStringContainsString('dir="{{ $isRtl ? \'rtl\' : \'ltr\' }}"', $view);

        $this->assertStringContainsString('Idempotency-Key', $scripts);
        $this->assertStringContainsString('franchise.fees.calculate', $scripts);
        $this->assertStringContainsString('ROUTES.submit', $scripts);
        $this->assertStringContainsString('ROUTES.approve', $scripts);
        $this->assertStringContainsString('ROUTES.adjust', $scripts);
        $this->assertStringContainsString('ROUTES.show', $scripts);
        $this->assertStringContainsString('contractEdit', $scripts);
        $this->assertStringContainsString('credit_note', $view);
        $this->assertStringContainsString('debit_note', $view);
        $this->assertStringNotContainsString('rulesStore', $scripts);
        $this->assertStringNotContainsString('ff-edit-rule', $scripts);
    }

    public function test_fees_index_lists_only_contract_linked_rules(): void
    {
        $controller = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseFeeController.php'));
        $this->assertStringContainsString("whereNotNull('contract_id')", $controller);
        $this->assertStringContainsString('Contract is the single source of truth', $controller);
    }

    public function test_fee_engine_safety_invariants_remain(): void
    {
        $sales = file_get_contents($this->repoPath('Modules/Franchise/Services/FranchiseFeeSalesBasisService.php'));
        $this->assertStringContainsString('Never includes franchise_supply_orders', $sales);
        $this->assertStringContainsString('isFranchiseSupply', $sales);

        $accruals = file_get_contents($this->repoPath('Modules/Franchise/Services/FranchiseFeeAccrualService.php'));
        $this->assertStringContainsString("'rule_snapshot'", $accruals);
        $this->assertStringContainsString('Does not mutate POS', $accruals);

        $adjust = file_get_contents($this->repoPath('Modules/Franchise/Services/FranchiseFeeAccrualService.php'));
        $this->assertStringContainsString('function addAdjustment', $adjust);
        $this->assertStringContainsString('fee_amount', $adjust);
    }

    public function test_fees_ui_lang_keys_localized(): void
    {
        $ar = include $this->repoPath('Modules/Franchise/resources/lang/ar/lang.php');
        $en = include $this->repoPath('Modules/Franchise/resources/lang/en/lang.php');

        foreach ([
            'fees_tab',
            'fees_tab_hint',
            'fees_isolation_note',
            'fees_rules_section',
            'fees_rules_readonly_hint',
            'fees_open_contract',
            'fees_calculate_section',
            'fees_accruals_section',
            'fees_run_calculate',
            'fees_drilldown_title',
            'fees_rule_used',
            'fees_txn_ref',
            'fees_exclusion_franchise_supply',
            'fees_adjust_hint',
            'fee_type_royalty',
            'fee_type_marketing',
            'fees_status_calculated',
            'fees_status_approved',
        ] as $key) {
            $this->assertArrayHasKey($key, $ar);
            $this->assertArrayHasKey($key, $en);
            $this->assertNotSame('', $ar[$key]);
            $this->assertNotSame('', $en[$key]);
        }

        $this->assertStringNotContainsString('Royalty', $ar['fees_tab_hint']);
        $this->assertStringNotContainsString('Marketing', $ar['fees_tab_hint']);
        $this->assertStringNotContainsString('Royalty', $ar['fee_type_royalty']);
        $this->assertStringNotContainsString('Marketing', $ar['fee_type_marketing']);
    }
}
