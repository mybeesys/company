<?php

namespace Tests\Unit;

use Modules\Franchise\Support\FranchisePermissions;
use Modules\General\Services\Notifications\NotificationCatalog;
use PHPUnit\Framework\TestCase;

class FranchiseProductApprovalNotifyTest extends TestCase
{
    public function test_catalog_has_franchise_product_pending_for_hq_product_managers(): void
    {
        $entry = NotificationCatalog::get('franchise_product_pending');

        $this->assertNotNull($entry);
        $this->assertSame('franchise', $entry['module']);
        $this->assertSame('warning', $entry['severity']);
        $this->assertFalse($entry['notify_actor']);
        $this->assertContains(FranchisePermissions::PRODUCTS_SHOW, $entry['ems_permissions']);
        $this->assertContains(FranchisePermissions::PRODUCTS_UPDATE, $entry['ems_permissions']);
        $this->assertStringContainsString('{product_name}', $entry['body']['ar']);
        $this->assertStringContainsString('{franchise_name}', $entry['body']['en']);
    }

    public function test_create_product_and_manage_view_wire_pending_notification_deep_link(): void
    {
        $controller = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/ProductController.php');
        $notifier = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseProductApprovalNotifier.php');
        $view = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/resources/views/products/manage.blade.php');
        $navbar = file_get_contents(dirname(__DIR__, 2).'/resources/views/components/navBar.blade.php');

        $this->assertStringContainsString('FranchiseProductApprovalNotifier', $controller);
        $this->assertStringContainsString('notifyPendingProduct', $controller);
        $this->assertStringContainsString("SystemNotify::send", $notifier);
        $this->assertStringContainsString("'franchise_product_pending'", $notifier);
        $this->assertStringContainsString("'tab' => 'approvals'", $notifier);
        $this->assertStringContainsString('applyNotificationDeepLink', $view);
        $this->assertStringContainsString("params.get('franchise_id')", $view);
        $this->assertStringContainsString("tab === 'approvals'", $view);
        $this->assertStringContainsString('module_franchise', $navbar);
    }

    public function test_approval_deep_link_helper_shape(): void
    {
        $notifier = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseProductApprovalNotifier.php');
        $this->assertStringContainsString('function approvalDeepLink', $notifier);
        $this->assertStringContainsString("route('franchise.products.index'", $notifier);
    }

    public function test_catalog_has_franchise_supply_status_changed_for_hq(): void
    {
        $entry = NotificationCatalog::get('franchise_supply_status_changed');

        $this->assertNotNull($entry);
        $this->assertSame('franchise', $entry['module']);
        $this->assertFalse($entry['notify_actor']);
        $this->assertContains(FranchisePermissions::SUPPLY_SHOW, $entry['ems_permissions']);
        $this->assertContains(FranchisePermissions::SUPPLY_UPDATE, $entry['ems_permissions']);
        $this->assertStringContainsString('{from_status}', $entry['body']['ar']);
        $this->assertStringContainsString('{to_status}', $entry['body']['en']);
    }

    public function test_supply_status_changes_notify_and_history_is_exposed(): void
    {
        $service = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseSupplyOrderService.php');
        $notifier = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseSupplyNotifier.php');
        $controller = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Http/Controllers/FranchiseSupplyOrderController.php');
        $index = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/resources/views/supply/index.blade.php');
        $show = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/resources/views/supply/show.blade.php');

        $this->assertStringContainsString('FranchiseSupplyNotifier::notifyStatusChanged', $service);
        $this->assertStringContainsString('function statusHistory', $service);
        $this->assertStringContainsString("'franchise_supply_status_changed'", $notifier);
        $this->assertStringContainsString('statusHistory($order)', $controller);
        $this->assertStringContainsString("deepParams.get('order_id')", $index);
        $this->assertStringContainsString('fs-history-table', $show);
        $this->assertStringContainsString('supply_history_title', $show);
        $this->assertStringContainsString('supply_history_table_hint', $show);
        $this->assertStringContainsString('orderByDesc(\'id\')', $service);
        $this->assertStringContainsString('fs-status-badge', $show);
    }
}
