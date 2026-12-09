<?php

declare(strict_types=1);

namespace Modules\Franchise\Support;

use Modules\Franchise\Models\FranchiseSupplyOrder;
use Modules\Franchise\Models\FranchiseSupplyOrderLine;
use Modules\Franchise\Services\FranchiseSupplyUnitResolver;
use Modules\Product\Models\Product;

/**
 * Supply transfer pricing aligned with My Bee invoice line math:
 * line_total = qty × unit_price (4dp), draft tax/discount left at 0 until normal invoice finalize.
 */
final class FranchiseSupplyPricing
{
    /**
     * Resolve unit transfer price without inventing values.
     *
     * @return array{unit_price:float, priced:bool, source:string}
     */
    public static function resolveUnitPrice(
        float|int|string|null $explicitUnitCost,
        float|int|string|null $productPrice,
        float|int|string|null $productCost,
        bool $preferSupplierCost = false,
    ): array {
        if ($explicitUnitCost !== null && $explicitUnitCost !== '') {
            return [
                'unit_price' => max(0.0, round((float) $explicitUnitCost, 4)),
                'priced' => true,
                'source' => 'line_unit_cost',
            ];
        }

        if ($preferSupplierCost) {
            $cost = $productCost !== null && $productCost !== '' ? (float) $productCost : null;
            if ($cost !== null && $cost > 0) {
                return [
                    'unit_price' => round($cost, 4),
                    'priced' => true,
                    'source' => 'product_cost',
                ];
            }
        }

        $price = $productPrice !== null && $productPrice !== '' ? (float) $productPrice : null;
        if ($price !== null && $price > 0) {
            return [
                'unit_price' => round($price, 4),
                'priced' => true,
                'source' => 'product_price',
            ];
        }

        $costFallback = $productCost !== null && $productCost !== '' ? (float) $productCost : null;
        if ($costFallback !== null && $costFallback > 0) {
            return [
                'unit_price' => round($costFallback, 4),
                'priced' => true,
                'source' => 'product_cost_fallback',
            ];
        }

        return [
            'unit_price' => 0.0,
            'priced' => false,
            'source' => 'unset',
        ];
    }

    public static function lineTotal(float $qty, float $unitPrice): float
    {
        return round(max(0.0, $qty) * max(0.0, $unitPrice), 4);
    }

    /**
     * Same 2dp VAT math as purchase/sales invoices, without discounts.
     *
     * @return array{net:float, vat:float, gross:float}
     */
    public static function lineTaxBreakdown(float $qty, float $unitPrice, float $rate, bool $inclusive): array
    {
        $qty = max(0.0, $qty);
        $unitPrice = max(0.0, $unitPrice);
        $rate = max(0.0, $rate);
        $entered = round($qty * $unitPrice, 2);

        if ($inclusive && $rate > 0) {
            $gross = $entered;
            $net = round($gross / (1 + ($rate / 100)), 2);
            $vat = round(max(0.0, $gross - $net), 2);

            return ['net' => $net, 'vat' => $vat, 'gross' => $gross];
        }

        $net = $entered;
        if ($rate <= 0 || $qty <= 0) {
            return ['net' => $net, 'vat' => 0.0, 'gross' => $net];
        }

        $unitGross = round(($net / $qty) * (1 + ($rate / 100)), 2);
        $gross = round($unitGross * $qty, 2);
        $vat = round(max(0.0, $gross - $net), 2);

        return ['net' => $net, 'vat' => $vat, 'gross' => $gross];
    }

    /**
     * Qty used for financial preview according to current supply status / moment.
     */
    public static function effectiveQtyForStatus(FranchiseSupplyOrderLine $line, string $statusOrMoment): float
    {
        $moment = match ($statusOrMoment) {
            FranchiseSupplyStatuses::SHIPPED,
            FranchiseSupplyStatuses::PARTIALLY_RECEIVED,
            'shipment' => 'shipment',
            FranchiseSupplyStatuses::RECEIVED,
            FranchiseSupplyStatuses::CLOSED,
            'receipt' => 'receipt',
            FranchiseSupplyStatuses::APPROVED,
            FranchiseSupplyStatuses::PARTIALLY_APPROVED,
            FranchiseSupplyStatuses::PREPARING,
            'approval' => 'approval',
            default => 'requested',
        };

        if ($moment === 'requested') {
            return max(0.0, round((float) $line->requested_qty, 4));
        }

        return FranchiseSupplyUnitResolver::billableQty(
            (float) $line->requested_qty,
            $line->approved_qty !== null ? (float) $line->approved_qty : null,
            (float) $line->shipped_qty,
            (float) $line->received_qty,
            $moment,
        );
    }

    /**
     * @param  iterable<FranchiseSupplyOrderLine>  $lines
     * @return array{
     *   currency_decimals:int,
     *   lines: list<array<string, mixed>>,
     *   subtotal: float,
     *   discount: float,
     *   tax: float,
     *   total: float,
     *   unpriced_lines: int,
     *   qty_basis: string,
     *   mirrors_invoice_draft: bool,
     *   tax_note: string
     * }
     */
    public static function summarizeOrder(FranchiseSupplyOrder $order, ?string $qtyBasis = null): array
    {
        $basis = $qtyBasis ?: (string) $order->status;
        $rows = [];
        $subtotal = 0.0;
        $taxTotal = 0.0;
        $grossTotal = 0.0;
        $unpriced = 0;
        $appliedVat = false;

        foreach ($order->lines as $line) {
            $qty = self::effectiveQtyForStatus($line, $basis);
            $unitPrice = max(0.0, round((float) ($line->unit_cost ?? 0), 4));
            $priced = $line->unit_cost !== null && (float) $line->unit_cost > 0;
            if (! $priced) {
                $unpriced++;
            }
            $rate = (float) ($line->tax_rate ?? 0);
            $inclusive = (bool) ($line->tax_inclusive ?? false);
            $taxed = self::lineTaxBreakdown($qty, $unitPrice, $rate, $inclusive);
            if ($rate > 0) {
                $appliedVat = true;
            }
            $subtotal += $taxed['net'];
            $taxTotal += $taxed['vat'];
            $grossTotal += $taxed['gross'];

            $rows[] = [
                'line_id' => $line->id,
                'product_id' => $line->product_id,
                'product_name' => $line->product_name_snapshot,
                'unit_id' => $line->unit_id,
                'unit_name' => $line->unit_name_snapshot,
                'qty' => $qty,
                'requested_qty' => (float) $line->requested_qty,
                'approved_qty' => $line->approved_qty !== null ? (float) $line->approved_qty : null,
                'shipped_qty' => (float) $line->shipped_qty,
                'received_qty' => (float) $line->received_qty,
                'unit_price' => $unitPrice,
                'line_total' => $taxed['gross'],
                'total_before_vat' => $taxed['net'],
                'vat_value' => $taxed['vat'],
                'tax_rate' => $rate,
                'tax_inclusive' => $inclusive,
                'priced' => $priced,
                'discrepancy_qty' => (float) $line->discrepancy_qty,
            ];
        }

        $subtotal = round($subtotal, 2);
        $taxTotal = round($taxTotal, 2);
        $grossTotal = round($grossTotal, 2);

        return [
            'currency_decimals' => 2,
            'lines' => $rows,
            'subtotal' => $subtotal,
            'discount' => 0.0,
            'tax' => $taxTotal,
            'total' => $grossTotal,
            'unpriced_lines' => $unpriced,
            'qty_basis' => $basis,
            'mirrors_invoice_draft' => ! $appliedVat,
            'tax_note' => $appliedVat ? 'line_vat_applied' : 'draft_zero_tax_until_invoice_finalize',
        ];
    }

    /**
     * Resolve and persist price for a product when creating/updating supply lines.
     *
     * @return array{unit_price:float, priced:bool, source:string}
     */
    public static function resolveForProduct(Product $product, float|int|string|null $explicitUnitCost, bool $preferSupplierCost): array
    {
        return self::resolveUnitPrice(
            $explicitUnitCost,
            $product->price ?? null,
            $product->cost ?? null,
            $preferSupplierCost,
        );
    }

    public static function formatMoney(float $amount, int $decimals = 2): string
    {
        return number_format($amount, $decimals, '.', '');
    }
}
