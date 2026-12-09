<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class FranchiseCompanyFormUiWiringTest extends TestCase
{
    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function test_company_create_edit_routes_and_controller(): void
    {
        $routes = file_get_contents($this->repoPath('Modules/Franchise/routes/web.php'));
        $this->assertStringContainsString("name('companies.create')", $routes);
        $this->assertStringContainsString("name('companies.edit')", $routes);
        $createPos = strpos($routes, "name('companies.create')");
        $showPos = strpos($routes, "name('companies.show')");
        $this->assertNotFalse($createPos);
        $this->assertNotFalse($showPos);
        $this->assertLessThan($showPos, $createPos);

        $controller = file_get_contents($this->repoPath('Modules/Franchise/Http/Controllers/FranchiseCompanyController.php'));
        $this->assertStringContainsString('function create', $controller);
        $this->assertStringContainsString('function edit', $controller);
        $this->assertStringContainsString('accountsForSelect', $controller);
        $this->assertStringContainsString("route('franchise.companies.edit'", $controller);
        $this->assertStringContainsString("route('franchise.companies.show'", $controller);
    }

    public function test_company_form_page_is_structured_page_not_modal(): void
    {
        $form = file_get_contents($this->repoPath('Modules/Franchise/resources/views/companies/form.blade.php'));
        $list = file_get_contents($this->repoPath('Modules/Franchise/resources/views/companies/partials/list.blade.php'));
        $show = file_get_contents($this->repoPath('Modules/Franchise/resources/views/companies/show.blade.php'));

        $this->assertStringContainsString('franchise-company-form', $form);
        $this->assertStringContainsString('franchisee_identity_section', $form);
        $this->assertStringContainsString('franchisee_location_section', $form);
        $this->assertStringContainsString('franchisee_contact_section', $form);
        $this->assertStringContainsString('franchisee_commercial_section', $form);
        $this->assertStringContainsString('product_permission_cards', $form);
        $this->assertStringContainsString('fcf-preview', $form);
        $this->assertStringContainsString('franchise_company_form', $form);

        $this->assertStringContainsString('franchise.companies.create', $list);
        $this->assertStringNotContainsString('company-modal', $list);
        $this->assertStringNotContainsString('addCompanyModal', $list);

        $this->assertStringContainsString('franchise.companies.edit', $show);
    }

    public function test_company_form_lang_keys_exist_ar_en(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $lang = include $this->repoPath("Modules/Franchise/resources/lang/{$locale}/lang.php");
            foreach ([
                'edit_franchisee',
                'franchisee_form_page_hint',
                'franchisee_identity_section',
                'franchisee_location_section',
                'franchisee_contact_section',
                'franchisee_commercial_section',
                'franchisee_live_preview',
                'permission_absolute_hint',
                'permission_request_hint',
                'permission_denied_hint',
            ] as $key) {
                $this->assertArrayHasKey($key, $lang, "Missing {$key} in {$locale}");
                $this->assertNotSame('', $lang[$key]);
            }
        }
    }
}
