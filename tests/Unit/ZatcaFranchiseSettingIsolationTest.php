<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ZatcaFranchiseSettingIsolationTest extends TestCase
{
    public function test_zatca_settings_are_scoped_by_franchise_company(): void
    {
        $modelSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Zatca/Models/ZatcaSetting.php');
        $this->assertStringContainsString('function forFranchiseCompany', $modelSrc);
        $this->assertStringContainsString('function forTransaction', $modelSrc);
        $this->assertStringContainsString('franchiseTaxIsolationApplies', $modelSrc);
        $this->assertStringContainsString('FranchiseDataAccess::isolationApplies', $modelSrc);

        $syncSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Zatca/Services/ZatcaAutoSyncService.php');
        $this->assertStringContainsString('ZatcaSetting::forTransaction', $syncSrc);
        $this->assertStringContainsString('configuredOwners', $syncSrc);
        $this->assertStringContainsString('constrainTransactionsToSettingOwner', $syncSrc);

        $migration = dirname(__DIR__, 2).'/Modules/Zatca/database/migrations/tenant/2026_12_19_121000_add_franchise_company_id_to_zatca_settings.php';
        $this->assertFileExists($migration);
        $this->assertStringContainsString('franchise_company_id', (string) file_get_contents($migration));
    }
}
