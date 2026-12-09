<?php

declare(strict_types=1);

namespace Modules\Franchise\Services;

use Illuminate\Validation\ValidationException;
use Modules\Product\Models\UnitTransfer;

/**
 * Resolves product UnitTransfer rows the same way My Bee sales/purchases do (unit_id = transfer id).
 */
final class FranchiseSupplyUnitResolver
{
    /**
     * @return array{unit_id:int, unit_name:string}
     */
    public function resolveForProduct(int $productId, int|string|null $rawUnit = null, bool $allowMissing = false): array
    {
        if ($productId <= 0) {
            throw ValidationException::withMessages([
                'product_id' => __('franchise::lang.supply_qty_invalid'),
            ]);
        }

        if ($rawUnit !== null && $rawUnit !== '') {
            if (is_numeric($rawUnit)) {
                $transfer = UnitTransfer::query()
                    ->where('product_id', $productId)
                    ->whereKey((int) $rawUnit)
                    ->first();
                if ($transfer) {
                    return $this->pack($transfer);
                }

                // Accept orphan numeric id only when it exists globally (legacy rows).
                $any = UnitTransfer::query()->find((int) $rawUnit);
                if ($any) {
                    return $this->pack($any);
                }
            }

            $raw = trim((string) $rawUnit);
            $byName = UnitTransfer::query()
                ->where('product_id', $productId)
                ->where(function ($q) use ($raw) {
                    $q->where('unit1', $raw)->orWhere('unit2', $raw);
                })
                ->orderByDesc('default')
                ->orderByDesc('primary')
                ->first();
            if ($byName) {
                return $this->pack($byName);
            }
        }

        $default = UnitTransfer::query()
            ->where('product_id', $productId)
            ->orderByDesc('default')
            ->orderByDesc('primary')
            ->orderBy('id')
            ->first();

        if ($default) {
            return $this->pack($default);
        }

        if ($allowMissing) {
            return ['unit_id' => 0, 'unit_name' => ''];
        }

        throw ValidationException::withMessages([
            'unit_id' => __('franchise::lang.supply_unit_missing', ['product' => $productId]),
        ]);
    }

    /**
     * Billable quantity for a supply line at a billing moment (4dp, never negative).
     */
    public static function billableQty(
        float $requested,
        ?float $approved,
        float $shipped,
        float $received,
        string $moment,
    ): float {
        $qty = match ($moment) {
            'receipt' => $received > 0 ? $received : ($shipped > 0 ? $shipped : ($approved ?? $requested)),
            'shipment' => $shipped > 0 ? $shipped : ($approved ?? $requested),
            default => $approved ?? $requested,
        };

        return max(0.0, round((float) $qty, 4));
    }

    /**
     * @return array{unit_id:int, unit_name:string}
     */
    private function pack(UnitTransfer $transfer): array
    {
        $name = trim((string) ($transfer->unit1 ?? ''));
        if ($name === '') {
            $name = trim((string) ($transfer->unit2 ?? ''));
        }

        return [
            'unit_id' => (int) $transfer->id,
            'unit_name' => $name !== '' ? $name : ('#'.$transfer->id),
        ];
    }
}
