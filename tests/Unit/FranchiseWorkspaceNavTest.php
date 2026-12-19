<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class FranchiseWorkspaceNavTest extends TestCase
{
    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function test_sidebar_keeps_companies_and_franchisee_requests_with_badge(): void
    {
        $menu = file_get_contents($this->repoPath('config/menu.php'));
        $this->assertStringContainsString("'name' => 'franchise_com'", $menu);
        $this->assertStringContainsString("'name' => 'franchisee_requests'", $menu);
        $this->assertStringContainsString('franchise/products-management?tab=approvals', $menu);
        $this->assertStringContainsString("'badge' => 'pending_approvals'", $menu);
        $this->assertStringContainsString("'grantor_only' => true", $menu);
        $this->assertStringContainsString("'name' => 'franchise_reports'", $menu);
        $this->assertStringContainsString("'url' => 'franchise/reports'", $menu);
        $this->assertStringNotContainsString("'name' => 'branches_mgmt'", $menu);
        $this->assertStringNotContainsString("'name' => 'custom_menus_mgmt'", $menu);
        $this->assertStringNotContainsString("'name' => 'franchise_product_mgmt'", $menu);

        $arMenu = include $this->repoPath('resources/lang/ar/menuItemLang.php');
        $enMenu = include $this->repoPath('resources/lang/en/menuItemLang.php');
        $this->assertSame('طلبات الممنوحين', $arMenu['franchisee_requests']);
        $this->assertSame('Franchisee requests', $enMenu['franchisee_requests']);
    }

    public function test_company_actions_open_requests_and_catalog(): void
    {
        $controller = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseCompanyController.php'));
        $this->assertStringContainsString('goto_company_requests', $controller);
        $this->assertStringContainsString('goto_company_catalog', $controller);
        $this->assertStringContainsString("'tab' => 'approvals'", $controller);
        $this->assertStringContainsString('FranchisePendingApprovals::countsByFranchise', $controller);
        $this->assertStringNotContainsString('goto_company_menus', $controller);
    }

    public function test_products_page_embeds_menu_permissions_tab(): void
    {
        $view = file_get_contents($this->repoPath('Modules/Franchise/resources/views/products/manage.blade.php'));
        $this->assertStringContainsString('tab_menus', $view);
        $this->assertStringContainsString('custom_menus.partials.embedded', $view);
        $this->assertStringContainsString("tab === 'menus'", $view);
        $this->assertStringContainsString('data-pending', $view);
        $this->assertStringContainsString('loadEmbeddedMenus', $view);
    }

    public function test_workspace_tabs_are_on_companies_branches_and_visits(): void
    {
        foreach ([
            'Modules/Franchise/resources/views/companies/index.blade.php',
            'Modules/Franchise/resources/views/branches/index.blade.php',
            'Modules/Franchise/resources/views/visits/index.blade.php',
        ] as $relative) {
            $view = file_get_contents($this->repoPath($relative));
            $this->assertStringContainsString('franchise::partials.workspace-nav', $view, $relative);
        }
    }

    public function test_lang_keys_exist(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $lang = include $this->repoPath("Modules/Franchise/resources/lang/{$locale}/lang.php");
            foreach ([
                'workspace_tab_companies',
                'workspace_tab_branches',
                'workspace_sub_branches',
                'workspace_sub_visits',
                'workspace_sub_ops',
                'goto_company_catalog',
                'goto_company_requests',
            ] as $key) {
                $this->assertArrayHasKey($key, $lang, "Missing {$key} in {$locale}");
            }
        }
    }
}
