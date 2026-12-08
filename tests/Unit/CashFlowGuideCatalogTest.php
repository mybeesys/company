<?php

declare(strict_types=1);

namespace Tests\Unit;

use Modules\Accounting\Support\CashFlowGuideCatalog;
use PHPUnit\Framework\TestCase;

class CashFlowGuideCatalogTest extends TestCase
{
    public function test_mappable_lines_exclude_pl_net_and_totals(): void
    {
        $byKey = [];
        foreach (CashFlowGuideCatalog::entries() as $entry) {
            $byKey[$entry['key']] = $entry;
        }

        $this->assertArrayHasKey('wc_inventory', $byKey);
        $this->assertTrue($byKey['wc_inventory']['mappable']);

        $this->assertArrayHasKey('wc_zakat', $byKey);
        $this->assertTrue($byKey['wc_zakat']['mappable']);

        $this->assertArrayHasKey('inv_ppe_purchase', $byKey);
        $this->assertTrue($byKey['inv_ppe_purchase']['mappable']);

        $this->assertArrayHasKey('net_profit_before_zakat', $byKey);
        $this->assertFalse($byKey['net_profit_before_zakat']['mappable']);
        $this->assertSame('pl_net_auto', $byKey['net_profit_before_zakat']['locked_reason']);

        $this->assertArrayHasKey('net_operating', $byKey);
        $this->assertFalse($byKey['net_operating']['mappable']);

        $this->assertTrue(CashFlowGuideCatalog::allowsMultiple('cash_opening'));
        $this->assertFalse(CashFlowGuideCatalog::allowsMultiple('wc_inventory'));
        $this->assertFalse(CashFlowGuideCatalog::allowsMultiple('inventory_obsolescence_provision'));
    }
}
