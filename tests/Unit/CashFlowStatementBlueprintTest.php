<?php

namespace Tests\Unit;

use Modules\Accounting\Support\CashFlowStatementBlueprint;
use PHPUnit\Framework\TestCase;

class CashFlowStatementBlueprintTest extends TestCase
{
    public function test_blueprint_covers_excel_sections_and_core_coa_prefixes(): void
    {
        $lines = CashFlowStatementBlueprint::lines();
        $keys = array_column($lines, 'key');

        $this->assertContains('operating_header', $keys);
        $this->assertContains('investing_header', $keys);
        $this->assertContains('financing_header', $keys);
        $this->assertContains('net_operating', $keys);
        $this->assertContains('net_investing', $keys);
        $this->assertContains('net_financing', $keys);
        $this->assertContains('cash_opening', $keys);
        $this->assertContains('cash_closing', $keys);

        $byKey = [];
        foreach ($lines as $line) {
            $byKey[$line['key']] = $line;
        }

        $this->assertSame(['115'], $byKey['wc_inventory']['gl_prefixes']);
        $this->assertSame(['113'], $byKey['wc_trade_receivables']['gl_prefixes']);
        $this->assertSame(['211'], $byKey['wc_trade_payables']['gl_prefixes']);
        $this->assertSame(['121'], $byKey['inv_ppe_purchase']['gl_prefixes']);
        $this->assertSame(['111', '112'], $byKey['cash_closing']['gl_prefixes']);
        $this->assertSame('wc_asset', $byKey['wc_inventory']['amount_role']);
        $this->assertSame('wc_asset', $byKey['wc_trade_receivables']['amount_role']);
        $this->assertSame('wc_asset', $byKey['wc_prepaid_expenses']['amount_role']);
        $this->assertSame('wc_asset', $byKey['wc_advances_staff']['amount_role']);
        $this->assertSame('wc_asset', $byKey['wc_tax_receivable']['amount_role']);
        $this->assertSame('wc_liability', $byKey['wc_accrued_expenses']['amount_role']);
        $this->assertSame('wc_liability', $byKey['wc_trade_payables']['amount_role']);
        $this->assertSame('wc_liability', $byKey['wc_tax_payable']['amount_role']);
        $this->assertSame('wc_liability', $byKey['wc_zakat']['amount_role']);
        $this->assertSame(['21304'], $byKey['wc_zakat']['gl_prefixes']);
        $this->assertSame('الزكاة الشرعية', $byKey['wc_zakat']['label_ar']);
        $this->assertNotContains('21304', $byKey['wc_tax_payable']['gl_prefixes']);
        $this->assertSame('wc_liability', $byKey['wc_short_term_employee']['amount_role']);
        $this->assertSame(['121'], $byKey['inv_ppe_purchase']['gl_prefixes']);
        $this->assertSame('شراء ممتلكات وآلات ومعدات', $byKey['inv_ppe_purchase']['label_ar']);
        $this->assertSame('wc_liability', $byKey['wc_customer_advances']['amount_role']);
        $this->assertSame('wc_liability', $byKey['wc_st_loans']['amount_role']);
        $this->assertSame('wc_liability', $byKey['wc_lease_current']['amount_role']);
        $this->assertSame('wc_liability', $byKey['wc_st_provisions']['amount_role']);
        $this->assertSame('wc_liability', $byKey['wc_partner_current']['amount_role']);
        $this->assertSame('wc_liability', $byKey['wc_lt_provisions']['amount_role']);
        $this->assertSame('wc_liability', $byKey['wc_eosb']['amount_role']);
        $this->assertSame('pl_net', $byKey['net_profit_before_zakat']['amount_role']);
        $this->assertSame('prior_period', $byKey['prior_period_adjustments']['amount_role']);
        $this->assertSame(['32401'], $byKey['prior_period_adjustments']['gl_prefixes']);
        $this->assertSame(['54'], $byKey['depreciation']['gl_prefixes']);
        $this->assertNotContains('122', $byKey['depreciation']['gl_prefixes']);
        $this->assertNotContains('124', $byKey['amortization']['gl_prefixes']);
        $this->assertNotContains('114', $byKey['doubtful_debts_provision']['gl_prefixes']);
        $this->assertNotContains('116', $byKey['inventory_obsolescence_provision']['gl_prefixes']);
        $this->assertSame('صافي ربح السنة / الفترة قبل الزكاة', $byKey['net_profit_before_zakat']['label_ar']);
        $this->assertSame('المخزون', $byKey['wc_inventory']['label_ar']);
    }

    public function test_detail_level_bounds(): void
    {
        $this->assertSame(3, CashFlowStatementBlueprint::DEFAULT_DETAIL_LEVEL);
        $this->assertSame(5, CashFlowStatementBlueprint::MAX_DETAIL_LEVEL);
    }
}
