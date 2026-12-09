<?php

namespace Tests\Unit;

use App\Helpers\FranchiseProductCatalog;
use PHPUnit\Framework\TestCase;

class FranchiseCatalogUniquenessTest extends TestCase
{
    private function franchisee(string $permission, int $franchiseId = 11): object
    {
        return new class($permission, $franchiseId)
        {
            public $franchise_id;

            public $franchise;

            public function __construct(string $permission, int $franchiseId)
            {
                $this->franchise_id = $franchiseId;
                $this->franchise = (object) ['product_permission' => $permission];
            }
        };
    }

    private function hqUser(): object
    {
        return new class
        {
            public $franchise_id = null;
        };
    }

    public function test_modes_map_to_hq_absolute_and_request(): void
    {
        $this->assertSame(
            FranchiseProductCatalog::UNIQUENESS_HQ_GLOBAL,
            FranchiseProductCatalog::uniquenessMode($this->hqUser())
        );
        $this->assertSame(
            FranchiseProductCatalog::UNIQUENESS_HQ_GLOBAL,
            FranchiseProductCatalog::uniquenessMode(null)
        );
        $this->assertSame(
            FranchiseProductCatalog::UNIQUENESS_FRANCHISEE_ABSOLUTE,
            FranchiseProductCatalog::uniquenessMode($this->franchisee('absolute'))
        );
        $this->assertSame(
            FranchiseProductCatalog::UNIQUENESS_FRANCHISEE_REQUEST,
            FranchiseProductCatalog::uniquenessMode($this->franchisee('request'))
        );
    }

    public function test_request_franchisee_can_reuse_ungranted_hq_or_other_franchisee_name(): void
    {
        $userA = $this->franchisee('request', 11);
        $grantedToA = [101]; // only product 101 is granted

        // HQ product with same name but NOT granted → allow
        $this->assertFalse(FranchiseProductCatalog::existingRowCollidesForUser(
            $userA,
            ['id' => 50, 'franchise_id' => null],
            $grantedToA
        ));

        // Other franchisee B product → allow
        $this->assertFalse(FranchiseProductCatalog::existingRowCollidesForUser(
            $userA,
            ['id' => 77, 'franchise_id' => 22],
            $grantedToA
        ));
    }

    public function test_request_franchisee_rejects_own_or_granted_duplicate(): void
    {
        $userA = $this->franchisee('request', 11);
        $grantedToA = [101, 202];

        // Own product → reject
        $this->assertTrue(FranchiseProductCatalog::existingRowCollidesForUser(
            $userA,
            ['id' => 9, 'franchise_id' => 11],
            $grantedToA
        ));

        // Granted HQ catalog row → reject
        $this->assertTrue(FranchiseProductCatalog::existingRowCollidesForUser(
            $userA,
            ['id' => 101, 'franchise_id' => null],
            $grantedToA
        ));
    }

    public function test_absolute_franchisee_collides_with_hq_catalog_but_not_other_franchisee(): void
    {
        $userA = $this->franchisee('absolute', 11);

        $this->assertTrue(FranchiseProductCatalog::existingRowCollidesForUser(
            $userA,
            ['id' => 1, 'franchise_id' => null],
            []
        ));
        $this->assertTrue(FranchiseProductCatalog::existingRowCollidesForUser(
            $userA,
            ['id' => 2, 'franchise_id' => 11],
            []
        ));
        $this->assertFalse(FranchiseProductCatalog::existingRowCollidesForUser(
            $userA,
            ['id' => 3, 'franchise_id' => 22],
            []
        ));
    }

    public function test_hq_user_always_treats_existing_row_as_collision(): void
    {
        $hq = $this->hqUser();

        $this->assertTrue(FranchiseProductCatalog::existingRowCollidesForUser(
            $hq,
            ['id' => 1, 'franchise_id' => null],
            []
        ));
        // Even franchisee-owned rows remain in HQ global uniqueness (legacy behaviour).
        $this->assertTrue(FranchiseProductCatalog::existingRowCollidesForUser(
            $hq,
            ['id' => 9, 'franchise_id' => 11],
            []
        ));
    }

    public function test_controllers_wire_franchise_scoped_uniqueness(): void
    {
        $product = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/ProductController.php');
        $ingredient = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/IngredientController.php');
        $category = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/CategoryController.php');
        $sub = file_get_contents(dirname(__DIR__, 2).'/Modules/Product/Http/Controllers/SubCategoryController.php');
        $helper = file_get_contents(dirname(__DIR__, 2).'/app/Helpers/FranchiseProductCatalog.php');

        $this->assertStringContainsString('constrainProductUniquenessQuery', $product);
        $this->assertStringContainsString('constrainProductUniquenessQuery', $ingredient);
        $this->assertStringContainsString('constrainOwnedCatalogUniquenessQuery', $category);
        $this->assertStringContainsString('constrainOwnedCatalogUniquenessQuery', $sub);
        $this->assertStringContainsString('UNIQUENESS_HQ_GLOBAL', $helper);
        $this->assertStringContainsString('existingRowCollidesForUser', $helper);
    }
}
