<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class LoyaltySettingsLocationTest extends TestCase
{
    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function test_sidebar_does_not_expose_duplicate_clients_suppliers_loyalty_page(): void
    {
        $menu = file_get_contents($this->repoPath('config/menu.php'));

        $this->assertStringNotContainsString("'name' => 'clients_suppliers_module'", $menu);
        $this->assertStringNotContainsString("'name' => 'clients_suppliers_settings'", $menu);
        $this->assertStringNotContainsString("'url' => 'client-supplier-setting'", $menu);
        $this->assertStringContainsString("'url' => 'general-setting'", $menu);
    }

    public function test_legacy_loyalty_page_redirects_to_general_settings_rewards_tab(): void
    {
        $controller = file_get_contents($this->repoPath('Modules/ClientsAndSuppliers/Http/Controllers/ClientSupplierSettingController.php'));
        $invoiceTab = file_get_contents($this->repoPath('Modules/General/resources/views/general-setting/invoice-tab.blade.php'));
        $rewards = file_get_contents($this->repoPath('Modules/General/resources/views/general-setting/reward_points.blade.php'));

        $this->assertStringContainsString("url('/general-setting').'#reward_points_tab'", $controller);
        $this->assertStringNotContainsString('clientsandsuppliers::settings.index', $controller);
        $this->assertStringNotContainsString('ClientSupplierSetting::updateOrCreate', $controller);

        $this->assertStringContainsString('href="#reward_points_tab"', $invoiceTab);
        $this->assertStringContainsString("route('update-reward-points')", $rewards);
        $this->assertStringContainsString('reward_points_settings', $rewards);
        $this->assertStringContainsString('name="enable_rp"', $rewards);
    }
}
