<?php

namespace Tests\Unit;

use Modules\Franchise\Models\FranchiseSupplyOrder;
use Modules\Franchise\Models\FranchiseSupplyOrderLine;
use Modules\Franchise\Support\FranchiseSupplyPricing;
use Modules\Franchise\Support\FranchiseSupplyStatuses;
use PHPUnit\Framework\TestCase;

class FranchiseSupplyPricingTest extends TestCase
{
    public function test_resolve_unit_price_prefers_explicit_then_product_price(): void
    {
        $explicit = FranchiseSupplyPricing::resolveUnitPrice(12.5, 9, 3, false);
        $this->assertSame(12.5, $explicit['unit_price']);
        $this->assertTrue($explicit['priced']);
        $this->assertSame('line_unit_cost', $explicit['source']);

        $fromPrice = FranchiseSupplyPricing::resolveUnitPrice(null, 9.25, 3, false);
        $this->assertSame(9.25, $fromPrice['unit_price']);
        $this->assertSame('product_price', $fromPrice['source']);

        $preferCost = FranchiseSupplyPricing::resolveUnitPrice(null, 9.25, 4.5, true);
        $this->assertSame(4.5, $preferCost['unit_price']);
        $this->assertSame('product_cost', $preferCost['source']);

        $unset = FranchiseSupplyPricing::resolveUnitPrice(null, 0, null, false);
        $this->assertSame(0.0, $unset['unit_price']);
        $this->assertFalse($unset['priced']);
        $this->assertSame('unset', $unset['source']);
    }

    public function test_line_total_matches_invoice_qty_times_price(): void
    {
        $this->assertSame(25.0, FranchiseSupplyPricing::lineTotal(2, 12.5));
        $this->assertSame(0.0, FranchiseSupplyPricing::lineTotal(5, 0));
        $this->assertSame(1.1111, FranchiseSupplyPricing::lineTotal(1, 1.11112));
    }

    public function test_summarize_order_builds_invoice_like_totals(): void
    {
        $order = new FranchiseSupplyOrder;
        $order->status = FranchiseSupplyStatuses::SUBMITTED;
        $order->setRelation('lines', collect([
            $this->line(1, 2, 10),
            $this->line(2, 1.5, 4),
        ]));

        $summary = FranchiseSupplyPricing::summarizeOrder($order);

        $this->assertSame(26.0, $summary['subtotal']);
        $this->assertSame(0.0, $summary['discount']);
        $this->assertSame(0.0, $summary['tax']);
        $this->assertSame(26.0, $summary['total']);
        $this->assertSame(0, $summary['unpriced_lines']);
        $this->assertTrue($summary['mirrors_invoice_draft']);
        $this->assertCount(2, $summary['lines']);
        $this->assertSame(20.0, $summary['lines'][0]['line_total']);
        $this->assertSame(6.0, $summary['lines'][1]['line_total']);
    }

    public function test_effective_qty_follows_status_basis(): void
    {
        $line = $this->line(1, 10, 5);
        $line->approved_qty = 8;
        $line->shipped_qty = 7;
        $line->received_qty = 6;

        $this->assertSame(10.0, FranchiseSupplyPricing::effectiveQtyForStatus($line, FranchiseSupplyStatuses::SUBMITTED));
        $this->assertSame(8.0, FranchiseSupplyPricing::effectiveQtyForStatus($line, FranchiseSupplyStatuses::APPROVED));
        $this->assertSame(7.0, FranchiseSupplyPricing::effectiveQtyForStatus($line, FranchiseSupplyStatuses::SHIPPED));
        $this->assertSame(6.0, FranchiseSupplyPricing::effectiveQtyForStatus($line, FranchiseSupplyStatuses::RECEIVED));
    }

    public function test_lang_and_wiring_cover_pricing_summary_and_localized_notes(): void
    {
        $ar = include dirname(__DIR__, 2).'/Modules/Franchise/resources/lang/ar/lang.php';
        $en = include dirname(__DIR__, 2).'/Modules/Franchise/resources/lang/en/lang.php';
        foreach ([
            'supply_billing_invoice_notice',
            'supply_billing_invoice_note',
            'supply_billing_moment_approval',
            'supply_unit_price',
            'supply_line_total',
            'supply_financial_summary',
            'supply_subtotal',
            'supply_total',
            'supply_unpriced_warning',
        ] as $key) {
            $this->assertArrayHasKey($key, $ar);
            $this->assertArrayHasKey($key, $en);
            $this->assertStringNotContainsString('Franchise supply FSO', $ar[$key]);
        }
        $this->assertStringContainsString('توريد فرنشايز', $ar['supply_billing_invoice_notice']);
        $this->assertStringContainsString(':ref', $ar['supply_billing_invoice_note']);

        $billing = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseSupplyBillingDraftService.php');
        $this->assertStringContainsString("supply_billing_invoice_note", $billing);
        $this->assertStringContainsString("supply_billing_invoice_notice", $billing);
        $this->assertStringNotContainsString("'notice' => 'franchise_supply:'", $billing);

        $create = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/resources/views/supply/create.blade.php');
        $show = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/resources/views/supply/show.blade.php');
        $this->assertStringContainsString('create-line-price', $create);
        $this->assertStringContainsString('supply_unit_price', $create);
        $this->assertStringContainsString('create-financial-summary', $create);
        $this->assertStringContainsString('supply_financial_summary', $show);
        $this->assertStringContainsString('supply_unit_price', $show);
        $this->assertStringContainsString('fs-totals-box', $show);

        $controller = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Http/Controllers/FranchiseSupplyOrderController.php');
        $this->assertStringContainsString('financialPayload', $controller);
        $this->assertStringContainsString("'price', 'cost'", $controller);
    }

    private function line(int $id, float $qty, float $unitCost): FranchiseSupplyOrderLine
    {
        $line = new FranchiseSupplyOrderLine;
        $line->id = $id;
        $line->product_id = $id * 10;
        $line->product_name_snapshot = 'P'.$id;
        $line->unit_id = 1;
        $line->unit_name_snapshot = 'حبة';
        $line->requested_qty = $qty;
        $line->approved_qty = null;
        $line->shipped_qty = 0;
        $line->received_qty = 0;
        $line->discrepancy_qty = 0;
        $line->unit_cost = $unitCost;

        return $line;
    }
}
