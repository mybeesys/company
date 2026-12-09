<?php

namespace Modules\Franchise\Services;

use Carbon\Carbon;
use Modules\Franchise\Support\FranchiseFeeTypes;

/**
 * Pure fee math — no DB / POS side effects.
 */
final class FranchiseFeeCalculator
{
    /**
     * @param  array{
     *   calc_method:string,
     *   percentage?:float|null,
     *   fixed_amount?:float|null,
     *   minimum_amount?:float|null,
     *   tiers?:list<array{min?:float,max?:float|null,rate?:float}>|null,
     *   waiver_from?:string|null,
     *   waiver_to?:string|null,
     *   waiver_percent?:float|null,
     *   temporary_discount_from?:string|null,
     *   temporary_discount_to?:string|null,
     *   temporary_discount_percent?:float|null
     * }  $rule
     * @return array{gross_fee: float, fee_amount: float, waiver_applied: float, discount_applied: float, method: string}
     */
    public function calculate(float $salesBasis, array $rule, Carbon|string $periodStart): array
    {
        $asOf = $periodStart instanceof Carbon ? $periodStart->copy()->startOfDay() : Carbon::parse($periodStart)->startOfDay();
        $method = (string) ($rule['calc_method'] ?? FranchiseFeeTypes::METHOD_PERCENTAGE);
        $gross = $this->grossFee($salesBasis, $method, $rule);

        $waiverPct = $this->activePercent(
            $asOf,
            $rule['waiver_from'] ?? null,
            $rule['waiver_to'] ?? null,
            $rule['waiver_percent'] ?? null
        );
        $afterWaiver = $gross * (1 - ($waiverPct / 100));

        $discountPct = $this->activePercent(
            $asOf,
            $rule['temporary_discount_from'] ?? null,
            $rule['temporary_discount_to'] ?? null,
            $rule['temporary_discount_percent'] ?? null
        );
        $fee = $afterWaiver * (1 - ($discountPct / 100));

        return [
            'gross_fee' => round($gross, 4),
            'fee_amount' => round(max(0, $fee), 4),
            'waiver_applied' => round($gross - $afterWaiver, 4),
            'discount_applied' => round($afterWaiver - $fee, 4),
            'method' => $method,
        ];
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function grossFee(float $salesBasis, string $method, array $rule): float
    {
        return match ($method) {
            FranchiseFeeTypes::METHOD_FIXED => (float) ($rule['fixed_amount'] ?? 0),
            FranchiseFeeTypes::METHOD_PERCENTAGE_WITH_MINIMUM => max(
                $salesBasis * (((float) ($rule['percentage'] ?? 0)) / 100),
                (float) ($rule['minimum_amount'] ?? 0)
            ),
            FranchiseFeeTypes::METHOD_TIERED => $this->tieredFee($salesBasis, $rule['tiers'] ?? []),
            default => $salesBasis * (((float) ($rule['percentage'] ?? 0)) / 100),
        };
    }

    /**
     * Progressive-style: apply each tier's rate to the portion of sales in that band.
     *
     * @param  list<array{min?:float|int, max?:float|int|null, rate?:float|int}>  $tiers
     */
    private function tieredFee(float $salesBasis, array $tiers): float
    {
        if ($tiers === []) {
            return 0.0;
        }

        usort($tiers, fn ($a, $b) => ((float) ($a['min'] ?? 0)) <=> ((float) ($b['min'] ?? 0)));

        $fee = 0.0;
        foreach ($tiers as $tier) {
            $min = (float) ($tier['min'] ?? 0);
            $max = array_key_exists('max', $tier) && $tier['max'] !== null ? (float) $tier['max'] : null;
            $rate = ((float) ($tier['rate'] ?? 0)) / 100;

            if ($salesBasis <= $min) {
                continue;
            }

            $upper = $max === null ? $salesBasis : min($salesBasis, $max);
            $portion = max(0, $upper - $min);
            $fee += $portion * $rate;
        }

        return $fee;
    }

    private function activePercent(Carbon $asOf, mixed $from, mixed $to, mixed $percent): float
    {
        if ($percent === null || (float) $percent <= 0) {
            return 0.0;
        }
        if ($from === null && $to === null) {
            return 0.0;
        }

        $fromDt = $from ? Carbon::parse($from)->startOfDay() : null;
        $toDt = $to ? Carbon::parse($to)->endOfDay() : null;

        if ($fromDt && $asOf->lt($fromDt)) {
            return 0.0;
        }
        if ($toDt && $asOf->gt($toDt)) {
            return 0.0;
        }

        return min(100.0, (float) $percent);
    }
}
