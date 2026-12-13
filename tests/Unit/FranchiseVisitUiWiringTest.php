<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class FranchiseVisitUiWiringTest extends TestCase
{
    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function test_visits_are_wired_in_routes_menu_and_views(): void
    {
        $routes = file_get_contents($this->repoPath('Modules/Franchise/routes/web.php'));
        $this->assertStringContainsString("name('visits.')", $routes);
        $this->assertStringContainsString('FranchiseVisitController', $routes);

        $menu = file_get_contents($this->repoPath('config/menu.php'));
        $this->assertStringNotContainsString("'name' => 'franchise_visits'", $menu);
        $this->assertStringNotContainsString("'url' => 'franchise/visits'", $menu);

        $workspace = file_get_contents($this->repoPath('Modules/Franchise/resources/views/partials/workspace-nav.blade.php'));
        $helper = file_get_contents($this->repoPath('Modules/Franchise/Support/FranchiseWorkspace.php'));
        $this->assertStringContainsString('workspace_sub_visits', $workspace);
        $this->assertStringContainsString("route('franchise.visits.index'", $helper);

        $arMenu = include $this->repoPath('resources/lang/ar/menuItemLang.php');
        $this->assertSame('تقييم الفروع', $arMenu['franchise_visits']);

        $report = file_get_contents($this->repoPath('Modules/Franchise/resources/views/visits/report.blade.php'));
        $this->assertStringContainsString('visit_report_title', $report);
        $this->assertStringContainsString('visit_issues', $report);

        $conduct = file_get_contents($this->repoPath('Modules/Franchise/resources/views/visits/conduct.blade.php'));
        $this->assertStringContainsString('visit_result_follow_up', $conduct);
        $this->assertStringContainsString('visit_result_unverified', $conduct);
        $this->assertStringContainsString('fv-check', $conduct);
        $this->assertStringContainsString('visit_custom_modal_title', $conduct);
        $this->assertStringContainsString('franchise.visits.custom-lists.store', $conduct);
        $this->assertStringContainsString('fvCustomOpen', $conduct);
        $this->assertStringContainsString('save_to_library', $conduct);
        $this->assertStringContainsString('visit_custom_quick_item', $conduct);
        $this->assertStringContainsString('visit_custom_keep_on_list', $conduct);

        $this->assertStringContainsString('custom-lists.store', $routes);
        $this->assertStringContainsString('custom-items.destroy', $routes);

        $create = file_get_contents($this->repoPath('Modules/Franchise/resources/views/visits/create.blade.php'));
        $this->assertStringContainsString('visit_open_followups', $create);
    }

    public function test_ops_visits_are_wired_as_additive_tab(): void
    {
        $routes = file_get_contents($this->repoPath('Modules/Franchise/routes/web.php'));
        $this->assertStringContainsString("name('ops-visits.')", $routes);
        $this->assertStringContainsString('FranchiseOpsVisitController', $routes);
        $this->assertStringContainsString("name('ops-visits.')", $routes);
        $this->assertStringContainsString("name('assign')", $routes);

        $menu = file_get_contents($this->repoPath('config/menu.php'));
        $this->assertStringNotContainsString("'name' => 'franchise_ops_visits'", $menu);
        $this->assertStringNotContainsString("'url' => 'franchise/ops-visits'", $menu);
        $this->assertStringContainsString("'name' => 'franchisee_requests'", $menu);

        $workspace = file_get_contents($this->repoPath('Modules/Franchise/resources/views/partials/workspace-nav.blade.php'));
        $helper = file_get_contents($this->repoPath('Modules/Franchise/Support/FranchiseWorkspace.php'));
        $this->assertStringContainsString('workspace_sub_ops', $workspace);
        $this->assertStringContainsString("route('franchise.ops-visits.index'", $helper);

        $arMenu = include $this->repoPath('resources/lang/ar/menuItemLang.php');
        $this->assertSame('متابعة تشغيل الفروع', $arMenu['franchise_ops_visits']);
        $this->assertSame('تقييم الفروع', $arMenu['franchise_visits']);

        $index = file_get_contents($this->repoPath('Modules/Franchise/resources/views/visits/index.blade.php'));
        $this->assertStringContainsString('ops_visit_assign_title', $index);
        $this->assertStringContainsString('franchise.ops-visits.assign', $index);
    }
}
