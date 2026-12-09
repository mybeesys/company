<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class FranchiseBranchFormUiWiringTest extends TestCase
{
    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function test_branch_create_edit_routes_and_controller(): void
    {
        $routes = file_get_contents($this->repoPath('Modules/Franchise/routes/web.php'));
        $this->assertStringContainsString("name('branches.create')", $routes);
        $this->assertStringContainsString("name('branches.edit')", $routes);

        $createPos = strpos($routes, "name('branches.create')");
        $editPos = strpos($routes, "name('branches.edit')");
        $this->assertNotFalse($createPos);
        $this->assertNotFalse($editPos);
        $this->assertLessThan($editPos, $createPos);

        $controller = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseBranchController.php'));
        $this->assertStringContainsString('function create', $controller);
        $this->assertStringContainsString('function edit', $controller);
        $this->assertStringContainsString('eligibleFranchisesForCreate', $controller);
        $this->assertStringContainsString('unite_no', $controller);
        $this->assertStringContainsString('assertCanAccessFranchiseBranch', $controller);
        $this->assertStringContainsString("unset(\$data['franchise_id'], \$data['is_franchise'])", $controller);
        $this->assertStringContainsString('branch_quota_reached', $controller);
    }

    public function test_branch_form_page_is_structured_not_modal(): void
    {
        $form = file_get_contents($this->repoPath('Modules/Franchise/resources/views/branches/form.blade.php'));
        $index = file_get_contents($this->repoPath('Modules/Franchise/resources/views/branches/index.blade.php'));

        $this->assertStringContainsString('franchise-branch-form', $form);
        $this->assertStringContainsString('branch_franchisee_section', $form);
        $this->assertStringContainsString('branch_identity_section', $form);
        $this->assertStringContainsString('branch_location_section', $form);
        $this->assertStringContainsString('branch_ops_section', $form);
        $this->assertStringContainsString('branch_quota_box', $form);
        $this->assertStringContainsString('fbf-preview', $form);
        $this->assertStringContainsString('franchise_branch_form', $form);

        $this->assertStringContainsString('franchise.branches.create', $index);
        $this->assertStringNotContainsString('kt_modal_branch', $index);
        $this->assertStringNotContainsString('addBranchModal', $index);
        $this->assertStringContainsString('branches_page_hint', $index);
    }

    public function test_branch_form_lang_keys_exist_ar_en(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $lang = include $this->repoPath("Modules/Franchise/resources/lang/{$locale}/lang.php");
            foreach ([
                'branches_page_hint',
                'branch_form_page_hint',
                'branch_franchisee_section',
                'branch_identity_section',
                'branch_location_section',
                'branch_ops_section',
                'branch_quota_reached',
                'branch_no_active_contract',
                'branch_no_capacity_hint',
                'branch_live_preview',
            ] as $key) {
                $this->assertArrayHasKey($key, $lang, "Missing {$key} in {$locale}");
                $this->assertNotSame('', $lang[$key]);
            }
        }
    }
}
