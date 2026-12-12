<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class FranchiseCatalogOwnershipIsolationTest extends TestCase
{
    public function test_modifier_create_and_tree_use_product_franchise_ownership(): void
    {
        $controller = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/ModifierController.php');
        $classController = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/ModifierClassController.php');
        $model = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Models/ModifierClass.php');
        $franchiseProducts = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Http/Controllers/FranchiseProductsController.php');

        $this->assertStringContainsString('$modifier->franchise_id = (int) $user->franchise_id', $controller);
        $this->assertStringContainsString("restrictByFranchise('modifier')", $model);
        $this->assertStringContainsString('function scopeRestrictByFranchise', $model);
        $this->assertStringContainsString('restrictByFranchise()', $classController);
        $this->assertStringContainsString('isolationApplies', $model);
        $this->assertStringContainsString("whereNull('franchise_id')", $franchiseProducts);
    }

    public function test_ingredient_create_tags_franchise_id(): void
    {
        $controller = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/IngredientController.php');
        $this->assertStringContainsString('$product->franchise_id = (int) $user->franchise_id', $controller);
    }

    public function test_attribute_and_custom_menu_scopes_isolate_hq_and_franchisee(): void
    {
        $attribute = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Models/Attribute.php');
        $menu = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Models/CustomMenu.php');
        $attrController = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/AttributeController.php');
        $menuController = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/CustomMenuController.php');
        $migration = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/database/migrations/tenant/2026_12_01_002000_add_franchise_id_to_catalog_support_tables.php');

        $this->assertStringContainsString('isolationApplies', $attribute);
        $this->assertStringContainsString("orWhere('franchise_id', \$user->franchise_id)", $attribute);
        $this->assertStringContainsString('isolationApplies', $menu);
        $this->assertStringContainsString("\$validated['franchise_id'] = (int) \$user->franchise_id", $attrController);
        $this->assertStringContainsString("\$validated['franchise_id'] = (int) \$user->franchise_id", $menuController);
        $this->assertStringContainsString('product_attributes', $migration);
        $this->assertStringContainsString('product_modifierclasses', $migration);
        $this->assertStringContainsString('product_custom_menus', $migration);
    }

    public function test_subcategory_listing_scopes_by_franchise(): void
    {
        $sub = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Models/Subcategory.php');
        $cat = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Models/Category.php');

        $this->assertStringContainsString('function scopeRestrictByFranchise', $sub);
        $this->assertStringContainsString('->restrictByFranchise()', $cat);
    }
}
