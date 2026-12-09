<?php

namespace Tests\Unit;

use App\Helpers\FranchiseProductCatalog;
use Modules\Franchise\Services\FranchiseFeeSalesBasisService;
use PHPUnit\Framework\TestCase;

class FranchiseIntegrationFixesTest extends TestCase
{
    public function test_ingredient_alias_normalizes_to_canonical_ingredint(): void
    {
        $this->assertSame('ingredint', FranchiseProductCatalog::normalizePermittedType('ingredient'));
        $this->assertSame('ingredint', FranchiseProductCatalog::normalizePermittedType('ingredint'));
        $this->assertSame('product', FranchiseProductCatalog::normalizePermittedType('product'));
        $this->assertTrue(FranchiseProductCatalog::isIngredientType('ingredient'));
        $this->assertTrue(FranchiseProductCatalog::isIngredientType('ingredint'));
        $this->assertFalse(FranchiseProductCatalog::isIngredientType('product'));
    }

    public function test_expand_permitted_types_matches_both_ingredient_spellings(): void
    {
        $fromCanonical = FranchiseProductCatalog::expandPermittedTypes('ingredint');
        $this->assertContains('ingredint', $fromCanonical);
        $this->assertContains('ingredient', $fromCanonical);

        $fromAlias = FranchiseProductCatalog::expandPermittedTypes('ingredient');
        $this->assertContains('ingredint', $fromAlias);
        $this->assertContains('ingredient', $fromAlias);

        $mixed = FranchiseProductCatalog::expandPermittedTypes(['product', 'ingredint']);
        $this->assertContains('product', $mixed);
        $this->assertContains('ingredint', $mixed);
        $this->assertContains('ingredient', $mixed);
    }

    public function test_denied_franchisee_cannot_create_catalog_items_including_categories(): void
    {
        $denied = new class
        {
            public $franchise_id = 4;

            public $franchise;

            public function __construct()
            {
                $this->franchise = (object) ['product_permission' => 'denied'];
            }
        };

        $this->assertFalse(FranchiseProductCatalog::canCreateCatalogItems($denied));
        $this->assertTrue(FranchiseProductCatalog::isDenied($denied));

        $hq = new class
        {
            public $franchise_id = null;
        };
        $this->assertTrue(FranchiseProductCatalog::canCreateCatalogItems($hq));

        $absolute = new class
        {
            public $franchise_id = 4;

            public $franchise;

            public function __construct()
            {
                $this->franchise = (object) ['product_permission' => 'absolute'];
            }
        };
        $this->assertTrue(FranchiseProductCatalog::canCreateCatalogItems($absolute));

        // Controllers must wire the shared gate on create paths.
        $category = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/CategoryController.php');
        $menu = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/CustomMenuController.php');
        $this->assertStringContainsString('assertCanCreateCatalogItems', $category);
        $this->assertStringContainsString('assertCanCreateCatalogItems', $menu);
    }

    public function test_excluded_products_drops_invoice_when_all_lines_excluded(): void
    {
        $result = FranchiseFeeSalesBasisService::applyProductExclusions(
            100.0,
            1.0,
            [
                ['product_id' => 10, 'amount' => 40],
                ['product_id' => 11, 'amount' => 60],
            ],
            [10, 11, 99],
        );

        $this->assertSame('excluded', $result['inclusion']);
        $this->assertSame('excluded_products', $result['exclusion_reason']);
        $this->assertSame(0.0, $result['contribution']);
        $this->assertSame(100.0, $result['excluded_line_amount']);
    }

    public function test_excluded_products_deducts_only_excluded_lines_on_mixed_invoice(): void
    {
        $result = FranchiseFeeSalesBasisService::applyProductExclusions(
            100.0,
            1.0,
            [
                ['product_id' => 10, 'amount' => 40],
                ['product_id' => 20, 'amount' => 60],
            ],
            [10],
        );

        $this->assertSame('included', $result['inclusion']);
        $this->assertNull($result['exclusion_reason']);
        $this->assertSame(60.0, $result['contribution']);
        $this->assertSame(40.0, $result['excluded_line_amount']);
        $this->assertSame('mixed_invoice_excluded_lines_deducted', $result['note']);
    }

    public function test_excluded_products_respects_sell_return_sign(): void
    {
        $result = FranchiseFeeSalesBasisService::applyProductExclusions(
            -100.0,
            -1.0,
            [
                ['product_id' => 10, 'amount' => 40],
                ['product_id' => 20, 'amount' => 60],
            ],
            [10],
        );

        // base -100, subtract excluded 40 * (-1) => -100 - (-40) = -60
        $this->assertSame(-60.0, $result['contribution']);
        $this->assertSame('included', $result['inclusion']);
    }

    public function test_exclude_tips_resolves_column_safely_when_missing(): void
    {
        $this->assertNull(FranchiseFeeSalesBasisService::resolveTipColumn([
            'id', 'total_before_tax', 'service_fee_amount', 'final_total',
        ]));

        $this->assertSame('tip_amount', FranchiseFeeSalesBasisService::resolveTipColumn([
            'id', 'tip_amount', 'total_before_tax',
        ]));

        $this->assertSame('tips', FranchiseFeeSalesBasisService::resolveTipColumn([
            'tips', 'final_total',
        ]));

        $this->assertContains('tip_amount', FranchiseFeeSalesBasisService::tipColumnCandidates());
    }

    public function test_empty_excluded_product_ids_leaves_contribution_unchanged(): void
    {
        $result = FranchiseFeeSalesBasisService::applyProductExclusions(
            88.5,
            1.0,
            [['product_id' => 1, 'amount' => 88.5]],
            [],
        );

        $this->assertSame(88.5, $result['contribution']);
        $this->assertSame('included', $result['inclusion']);
    }

    public function test_category_create_and_listing_wire_franchise_ownership(): void
    {
        $controller = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/CategoryController.php');
        $model = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Models/Category.php');
        $migration = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/database/migrations/tenant/2026_12_01_001000_add_franchise_id_to_product_categories_tables.php');

        $this->assertStringContainsString("\$validated['franchise_id'] = (int) \$user->franchise_id", $controller);
        $this->assertStringContainsString('restrictByFranchise()', $controller);
        $this->assertStringContainsString("where('franchise_id', \$user->franchise_id)", $model);
        $this->assertStringContainsString("whereNull('franchise_id')", $model);
        $this->assertStringContainsString("'franchise_id'", $model);
        $this->assertStringContainsString('product_categories', $migration);
        $this->assertStringContainsString('franchise_id', $migration);
    }
}
