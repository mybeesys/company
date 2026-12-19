<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class FranchiseSupplyUiWiringTest extends TestCase
{
    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function test_supply_index_lists_and_links_to_create_and_show(): void
    {
        $view = file_get_contents($this->repoPath('Modules/Franchise/resources/views/supply/index.blade.php'));

        $this->assertStringContainsString('supply-btn-create', $view);
        $this->assertStringContainsString('franchise.supply.create', $view);
        $this->assertStringNotContainsString('supplyCreateModal', $view);
        $this->assertStringNotContainsString('supplyDetailModal', $view);
        $this->assertStringContainsString('BOOT.routes.show}/${o.id}', $view);
        $this->assertStringContainsString("acts.push('approve')", $view);
        $this->assertStringContainsString("acts.push('ship')", $view);
        $this->assertStringContainsString("acts.push('receive')", $view);
        $this->assertStringContainsString('BOOT.routes.show + \'/\' + deepOrderId', $view);
        $this->assertStringNotContainsString('openDetail(', $view);
        $this->assertStringNotContainsString('create-line-price', $view);
    }

    public function test_supply_create_page_is_structured_form(): void
    {
        $create = file_get_contents($this->repoPath('Modules/Franchise/resources/views/supply/create.blade.php'));

        $this->assertStringContainsString('franchise-supply-create', $create);
        $this->assertStringContainsString('supply_create_page_hint', $create);
        $this->assertStringContainsString('supply_create_destination_section', $create);
        $this->assertStringContainsString('supply_create_lines_section', $create);
        $this->assertStringContainsString('supply_financial_summary', $create);
        $this->assertStringContainsString('supply_add_new_line', $create);
        $this->assertStringContainsString('sc-summary-cards', $create);
        $this->assertStringContainsString('create-line-price', $create);
        $this->assertStringContainsString('create-line-unit', $create);
        $this->assertStringContainsString('create-line-tax', $create);
        $this->assertStringContainsString('create-line-inclusive', $create);
        $this->assertStringContainsString('sales::lang.vat_percentage', $create);
        $this->assertStringContainsString('create-financial-summary', $create);
        $this->assertStringContainsString('create-save-draft', $create);
        $this->assertStringContainsString('create-save-submit', $create);
        $this->assertStringContainsString('supply_billing_credit_notice', $create);
        $this->assertStringContainsString('x-form.field-hint', $create);
        $this->assertStringNotContainsString('create-cash-account', $create);
        $this->assertStringNotContainsString('create-line-discount', $create);
        $this->assertStringNotContainsString('invoice_discount', $create);
        $this->assertStringContainsString('Idempotency-Key', $create);
        $this->assertStringContainsString('unit_cost', $create);
        $this->assertStringContainsString('BOOT.routes.store', $create);
    }

    public function test_supply_show_page_is_invoice_like_with_history_table(): void
    {
        $show = file_get_contents($this->repoPath('Modules/Franchise/resources/views/supply/show.blade.php'));

        $this->assertStringContainsString('franchise-supply-show', $show);
        $this->assertStringContainsString('supply_order_document', $show);
        $this->assertStringContainsString('supply_parties_grantor', $show);
        $this->assertStringContainsString('supply_billing_sell_draft', $show);
        $this->assertStringContainsString('supply_billing_purchase_draft', $show);
        $this->assertStringContainsString('supply_financial_summary', $show);
        $this->assertStringContainsString('supply_history_title', $show);
        $this->assertStringContainsString('fs-history-table', $show);
        $this->assertStringContainsString('supply_history_table_hint', $show);
        $this->assertStringContainsString('fs-status-badge', $show);
        $this->assertStringContainsString('st-shipped', $show);
        $this->assertStringContainsString('st-cancelled', $show);
        $this->assertStringContainsString('supply_history_at', $show);
        $this->assertStringContainsString('supply_history_status', $show);
        $this->assertStringNotContainsString('supply_history_from', $show);
        $this->assertStringNotContainsString('supply_history_to', $show);
        $this->assertStringContainsString('action-approved-qty', $show);
        $this->assertStringContainsString('action-shipped-qty', $show);
        $this->assertStringContainsString('action-received-qty', $show);
        $this->assertStringContainsString('${BOOT.routes.show}/${order.id}/${mode}', $show);
        $this->assertStringContainsString('Idempotency-Key', $show);
        $this->assertStringContainsString('detail-action-btn', $show);
        $this->assertStringContainsString('supply-settlement-panel', $show);
        $this->assertStringContainsString('supply_billing_credit_notice', $show);
        $this->assertStringContainsString('x-form.field-hint', $show);
        $this->assertStringContainsString('ki-information-5', $show);
        $this->assertStringContainsString('data-bs-toggle="tooltip"', $show);
    }

    public function test_supply_controller_create_show_and_route_order(): void
    {
        $controller = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseSupplyOrderController.php'));
        $routes = file_get_contents($this->repoPath('Modules/Franchise/routes/web.php'));

        $this->assertStringContainsString('function create', $controller);
        $this->assertStringContainsString("view('franchise::supply.create'", $controller);
        $this->assertStringContainsString('function establishments', $controller);
        $this->assertStringContainsString('function products', $controller);
        $this->assertStringContainsString('availableActions', $controller);
        $this->assertStringContainsString("view('franchise::supply.show'", $controller);
        $this->assertStringContainsString('statusHistory($order)', $controller);
        $this->assertStringContainsString("reference_no', 'like'", $controller);
        $this->assertStringContainsString('constrainEstablishmentColumn($query, \'establishment_id\')', $controller);

        $this->assertStringContainsString("->name('create')", $routes);
        $this->assertStringContainsString("->name('establishments')", $routes);
        $this->assertStringContainsString("->name('products')", $routes);
        $this->assertTrue(
            strpos($routes, "->name('create')") < strpos($routes, "->name('show')"),
            'create route must be registered before supply/{id}'
        );
        $this->assertTrue(
            strpos($routes, "->name('establishments')") < strpos($routes, "->name('show')"),
            'establishments route must be registered before supply/{id}'
        );
    }

    public function test_supply_lang_covers_workflow_create_and_history_labels(): void
    {
        $ar = include $this->repoPath('Modules/Franchise/resources/lang/ar/lang.php');
        $en = include $this->repoPath('Modules/Franchise/resources/lang/en/lang.php');

        foreach ([
            'supply_new_order',
            'supply_submit',
            'supply_approve',
            'supply_ship',
            'supply_receive',
            'supply_close',
            'supply_cancel',
            'supply_status_draft',
            'supply_order_document',
            'supply_create_page_hint',
            'supply_create_destination_section',
            'supply_create_lines_section',
            'supply_history_table_hint',
            'supply_history_at',
            'supply_history_status',
            'supply_history_actor',
        ] as $key) {
            $this->assertArrayHasKey($key, $ar);
            $this->assertArrayHasKey($key, $en);
            $this->assertNotSame('', $ar[$key]);
            $this->assertNotSame('', $en[$key]);
        }
    }
}
