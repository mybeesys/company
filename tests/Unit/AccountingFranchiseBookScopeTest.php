<?php

namespace Tests\Unit;

use Modules\Accounting\Support\AccountingFranchiseBookScope;
use Modules\Franchise\Support\FranchiseDataAccess;
use PHPUnit\Framework\TestCase;

class AccountingFranchiseBookScopeTest extends TestCase
{
    protected function tearDown(): void
    {
        FranchiseDataAccess::forgetIsolationMemo();
        parent::tearDown();
    }

    public function test_scope_is_inert_without_franchise_user_or_subscription_hook(): void
    {
        $src = file_get_contents(dirname(__DIR__, 2).'/Modules/Accounting/Support/AccountingFranchiseBookScope.php');
        $this->assertStringContainsString('FranchiseDataAccess::isolationApplies', $src);
        $this->assertStringContainsString('tenant_entitled', file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Support/FranchiseDataAccess.php'));
        $this->assertFalse(AccountingFranchiseBookScope::enabled((object) ['franchise_id' => null]));
        $this->assertSame('', AccountingFranchiseBookScope::partyKey(null, (object) ['franchise_id' => null]));
        $this->assertNull(AccountingFranchiseBookScope::establishmentIds(null, (object) ['franchise_id' => null]));
    }

    public function test_franchisee_user_enables_own_book(): void
    {
        $user = (object) ['franchise_id' => 11];
        $this->assertTrue(AccountingFranchiseBookScope::enabled($user));
        $this->assertSame('self', AccountingFranchiseBookScope::partyKey(null, $user));
        $this->assertFalse(AccountingFranchiseBookScope::includeUntaggedJournals(null, $user));
    }

    public function test_reports_and_engine_wire_the_scope(): void
    {
        $files = [
            'Modules/Accounting/Http/Controllers/AccountingReportsController.php',
            'Modules/Accounting/Services/BalanceSheetReportBuilder.php',
            'Modules/Accounting/Services/CashFlowReportService.php',
            'Modules/Accounting/Services/CashFlowAmountEngine.php',
            'Modules/Accounting/Services/CustomerSupplierStatementReportService.php',
            'Modules/Expense/Services/ExpenseReportService.php',
            'Modules/Accounting/Utils/AccountingUtil.php',
            'Modules/Accounting/Http/Controllers/TreeAccountsController.php',
        ];
        foreach ($files as $rel) {
            $src = file_get_contents(dirname(__DIR__, 2).'/'.$rel);
            $this->assertStringContainsString('AccountingFranchiseBookScope', $src, $rel);
        }
    }

    public function test_filter_partial_is_on_report_forms(): void
    {
        $files = [
            'Modules/Accounting/resources/views/reports/income-statement.blade.php',
            'Modules/Accounting/resources/views/reports/trial_balance.blade.php',
            'Modules/Accounting/resources/views/reports/balance_sheet.blade.php',
            'Modules/Accounting/resources/views/reports/journal_report.blade.php',
            'Modules/Accounting/resources/views/reports/expense_report.blade.php',
            'Modules/Accounting/resources/views/reports/cash_flow.blade.php',
            'Modules/Accounting/resources/views/reports/customers-suppliers-statement.blade.php',
            'Modules/Accounting/resources/views/reports/account_receivable_ageing_report.blade.php',
            'Modules/Accounting/resources/views/treeOfAccounts/ledger.blade.php',
        ];
        foreach ($files as $rel) {
            $src = file_get_contents(dirname(__DIR__, 2).'/'.$rel);
            $this->assertStringContainsString('franchise-book-filter', $src, $rel);
        }
    }
}
