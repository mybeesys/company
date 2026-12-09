<?php

namespace Tests\Unit;

use App\Helpers\FranchiseProductCatalog;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchiseeRolePermissions;
use Modules\Franchise\Support\FranchisePermissions;
use PHPUnit\Framework\TestCase;

class FranchiseP0IsolationTest extends TestCase
{
    public function test_denied_permission_blocks_catalog_create(): void
    {
        $user = new class
        {
            public $franchise_id = 7;

            public $franchise;

            public function __construct()
            {
                $this->franchise = (object) ['product_permission' => 'denied'];
            }
        };

        $this->assertTrue(FranchiseProductCatalog::isDenied($user));
        $this->assertFalse(FranchiseProductCatalog::canCreateCatalogItems($user));
        $this->assertTrue(FranchiseProductCatalog::restrictsToGrantedProductsOnly($user));
    }

    public function test_absolute_permission_allows_create_and_full_catalog(): void
    {
        $user = new class
        {
            public $franchise_id = 7;

            public $franchise;

            public function __construct()
            {
                $this->franchise = (object) ['product_permission' => 'absolute'];
            }
        };

        $this->assertFalse(FranchiseProductCatalog::isDenied($user));
        $this->assertTrue(FranchiseProductCatalog::canCreateCatalogItems($user));
        $this->assertFalse(FranchiseProductCatalog::restrictsToGrantedProductsOnly($user));
    }

    public function test_hq_user_is_unconstrained(): void
    {
        $user = new class
        {
            public $franchise_id = null;
        };

        $this->assertSame('absolute', FranchiseProductCatalog::permissionOf($user));
        $this->assertTrue(FranchiseProductCatalog::canCreateCatalogItems($user));
        $this->assertNull(FranchiseDataAccess::allowedEstablishmentIds($user));
        $this->assertFalse(FranchiseDataAccess::isFranchisee($user));
    }

    public function test_franchisee_role_denies_hub_admin_but_not_supply(): void
    {
        foreach (FranchiseeRolePermissions::deniedNamePrefixes() as $prefix) {
            $this->assertStringStartsWith('Franchise Companies.', $prefix);
        }

        $denied = FranchiseeRolePermissions::deniedNamePrefixes();
        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::COMPANIES_DELETE, $p)
        ));
        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::BRANCHES_CREATE, $p)
        ));
        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::PRODUCTS_UPDATE, $p)
        ));

        foreach ($denied as $prefix) {
            $this->assertFalse(str_starts_with(FranchisePermissions::SUPPLY_SHOW, $prefix));
            $this->assertFalse(str_starts_with(FranchisePermissions::FEES_SHOW, $prefix));
        }
    }
}
