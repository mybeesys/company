<?php

namespace Modules\Franchise\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\General\Models\Transaction;
use Modules\Sales\Support\TransactionPurpose;

/**
 * Builds net sales basis for franchise fees from finalized POS/sales docs only.
 * Never includes franchise_supply_orders.
 */
final class FranchiseFeeSalesBasisService
{
    /**
     * Candidate tip columns — applied only when present on `transactions`.
     *
     * @return list<string>
     */
    public static function tipColumnCandidates(): array
    {
        return ['tip_amount', 'tips', 'tip', 'gratuity', 'gratuity_amount'];
    }

    /**
     * @param  list<string>|null  $availableColumns  null = inspect Schema for transactions
     */
    public static function resolveTipColumn(?array $availableColumns = null): ?string
    {
        $columns = $availableColumns;
        if ($columns === null) {
            try {
                if (! Schema::hasTable('transactions')) {
                    return null;
                }
                $columns = Schema::getColumnListing('transactions');
            } catch (\Throwable) {
                return null;
            }
        }

        foreach (self::tipColumnCandidates() as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Apply excluded_product_ids to a transaction's signed contribution.
     *
     * @param  list<array{product_id:int, amount:float}>  $lines  amounts before tax, unsigned line values
     * @param  list<int>  $excludedProductIds
     * @return array{
     *   contribution: float,
     *   inclusion: 'included'|'excluded',
     *   exclusion_reason: ?string,
     *   excluded_line_amount: float,
     *   note: ?string
     * }
     */
    public static function applyProductExclusions(
        float $baseContribution,
        float $sign,
        array $lines,
        array $excludedProductIds,
    ): array {
        $excludedProductIds = array_values(array_unique(array_filter(array_map('intval', $excludedProductIds))));
        if ($excludedProductIds === [] || $lines === []) {
            return [
                'contribution' => round($baseContribution, 4),
                'inclusion' => 'included',
                'exclusion_reason' => null,
                'excluded_line_amount' => 0.0,
                'note' => null,
            ];
        }

        $excludedSet = array_fill_keys($excludedProductIds, true);
        $excludedAmount = 0.0;
        $includedAmount = 0.0;
        $hasAnyLine = false;

        foreach ($lines as $line) {
            $pid = (int) ($line['product_id'] ?? 0);
            $amount = abs((float) ($line['amount'] ?? 0));
            if ($pid <= 0) {
                continue;
            }
            $hasAnyLine = true;
            if (isset($excludedSet[$pid])) {
                $excludedAmount += $amount;
            } else {
                $includedAmount += $amount;
            }
        }

        if (! $hasAnyLine) {
            return [
                'contribution' => round($baseContribution, 4),
                'inclusion' => 'included',
                'exclusion_reason' => null,
                'excluded_line_amount' => 0.0,
                'note' => null,
            ];
        }

        // Invoice contains only excluded products → drop entirely.
        if ($includedAmount <= 0.0001 && $excludedAmount > 0) {
            return [
                'contribution' => 0.0,
                'inclusion' => 'excluded',
                'exclusion_reason' => 'excluded_products',
                'excluded_line_amount' => round($excludedAmount, 4),
                'note' => 'all_lines_excluded',
            ];
        }

        if ($excludedAmount <= 0.0001) {
            return [
                'contribution' => round($baseContribution, 4),
                'inclusion' => 'included',
                'exclusion_reason' => null,
                'excluded_line_amount' => 0.0,
                'note' => null,
            ];
        }

        // Mixed invoice: subtract excluded line net from signed contribution.
        $adjusted = round($baseContribution - ($excludedAmount * $sign), 4);

        return [
            'contribution' => $adjusted,
            'inclusion' => 'included',
            'exclusion_reason' => null,
            'excluded_line_amount' => round($excludedAmount, 4),
            'note' => 'mixed_invoice_excluded_lines_deducted',
        ];
    }

    /**
     * @param  list<int>  $establishmentIds
     * @param  array<string, mixed>  $settings
     * @return array{
     *   sales_basis_amount: float,
     *   included: list<array<string, mixed>>,
     *   excluded: list<array<string, mixed>>,
     *   summary: array<string, mixed>
     * }
     */
    public function collect(array $establishmentIds, Carbon $periodStart, Carbon $periodEnd, array $settings): array
    {
        $establishmentIds = array_values(array_filter(array_map('intval', $establishmentIds)));
        if ($establishmentIds === []) {
            return [
                'sales_basis_amount' => 0.0,
                'included' => [],
                'excluded' => [],
                'summary' => ['transaction_count' => 0, 'excluded_count' => 0],
            ];
        }

        $start = $periodStart->copy()->startOfDay();
        $end = $periodEnd->copy()->endOfDay();

        $tipColumn = ! empty($settings['exclude_tips']) ? self::resolveTipColumn() : null;

        $select = [
            'id', 'establishment_id', 'type', 'status', 'purpose', 'ref_no',
            'transaction_date', 'total_before_tax', 'discount_amount', 'tax_amount',
            'final_total', 'service_fee_amount',
        ];
        if ($tipColumn !== null) {
            $select[] = $tipColumn;
        }

        $rows = Transaction::query()
            ->withoutGlobalScope('franchiseEstablishmentIsolation')
            ->whereIn('establishment_id', $establishmentIds)
            ->whereIn('type', ['sell', 'sell-return'])
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('id')
            ->get($select);

        $shippingByTxn = [];
        if (! empty($settings['exclude_shipping']) && $rows->isNotEmpty()) {
            $shippingByTxn = DB::table('transaction_shippings')
                ->whereIn('transaction_id', $rows->pluck('id')->all())
                ->pluck('shipping_fees', 'transaction_id')
                ->map(fn ($v) => (float) $v)
                ->all();
        }

        $excludedProductIds = array_values(array_filter(array_map(
            'intval',
            is_array($settings['excluded_product_ids'] ?? null) ? $settings['excluded_product_ids'] : []
        )));

        $linesByTxn = [];
        if ($excludedProductIds !== [] && $rows->isNotEmpty() && Schema::hasTable('transaction_sell_lines')) {
            $lineRows = DB::table('transaction_sell_lines')
                ->whereIn('transaction_id', $rows->pluck('id')->all())
                ->get(['transaction_id', 'product_id', 'total_before_vat', 'unit_price', 'qyt', 'is_show']);

            foreach ($lineRows as $line) {
                if (isset($line->is_show) && (int) $line->is_show === 0) {
                    continue;
                }
                $amount = $line->total_before_vat !== null && $line->total_before_vat !== ''
                    ? (float) $line->total_before_vat
                    : ((float) ($line->unit_price ?? 0) * (float) ($line->qyt ?? 0));
                $linesByTxn[(int) $line->transaction_id][] = [
                    'product_id' => (int) $line->product_id,
                    'amount' => abs($amount),
                ];
            }
        }

        $included = [];
        $excluded = [];
        $basis = 0.0;

        foreach ($rows as $txn) {
            $amount = (float) ($txn->total_before_tax ?? 0);
            $sign = $txn->type === 'sell-return' ? -1.0 : 1.0;
            $contribution = round($amount * $sign, 4);

            $reason = $this->exclusionReason($txn, $settings);
            if ($reason !== null) {
                $excluded[] = $this->line($txn, $contribution, $amount, 'excluded', $reason);
                continue;
            }

            if (! empty($settings['exclude_service_fees']) && $txn->type === 'sell') {
                $contribution = round($contribution - (float) ($txn->service_fee_amount ?? 0), 4);
            }

            if (! empty($settings['exclude_shipping']) && $txn->type === 'sell') {
                $ship = (float) ($shippingByTxn[$txn->id] ?? 0);
                if ($ship > 0) {
                    $contribution = round($contribution - $ship, 4);
                }
            }

            if ($tipColumn !== null && $txn->type === 'sell') {
                $tip = (float) ($txn->{$tipColumn} ?? 0);
                if ($tip > 0) {
                    $contribution = round($contribution - $tip, 4);
                }
            }

            $productResult = self::applyProductExclusions(
                $contribution,
                $sign,
                $linesByTxn[(int) $txn->id] ?? [],
                $excludedProductIds,
            );

            if ($productResult['inclusion'] === 'excluded') {
                $excluded[] = $this->line(
                    $txn,
                    0.0,
                    $amount,
                    'excluded',
                    $productResult['exclusion_reason'],
                    [
                        'excluded_line_amount' => $productResult['excluded_line_amount'],
                        'note' => $productResult['note'],
                    ]
                );
                continue;
            }

            $contribution = $productResult['contribution'];
            $extra = null;
            if ($productResult['note'] !== null) {
                $extra = [
                    'excluded_line_amount' => $productResult['excluded_line_amount'],
                    'note' => $productResult['note'],
                ];
            }

            $included[] = $this->line($txn, $contribution, $amount, 'included', null, $extra);
            $basis += $contribution;
        }

        return [
            'sales_basis_amount' => round($basis, 4),
            'included' => $included,
            'excluded' => $excluded,
            'summary' => [
                'transaction_count' => count($included),
                'excluded_count' => count($excluded),
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'establishment_ids' => $establishmentIds,
                'excludes_supply_orders' => true,
                'excluded_product_ids' => $excludedProductIds,
                'exclude_tips' => (bool) ($settings['exclude_tips'] ?? false),
                'tip_column' => $tipColumn,
                'tips_exclusion_applied' => $tipColumn !== null,
                'tips_exclusion_note' => $tipColumn === null && ! empty($settings['exclude_tips'])
                    ? 'no_tip_column_on_transactions'
                    : null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $extra
     * @return array<string, mixed>
     */
    private function line(
        object $txn,
        float $contribution,
        float $amountBeforeTax,
        string $inclusion,
        ?string $reason,
        ?array $extra = null,
    ): array {
        $row = [
            'transaction_id' => (int) $txn->id,
            'establishment_id' => (int) $txn->establishment_id,
            'transaction_date' => (string) $txn->transaction_date,
            'transaction_type' => (string) $txn->type,
            'ref_no' => $txn->ref_no,
            'inclusion' => $inclusion,
            'exclusion_reason' => $reason,
            'amount_before_tax' => round($amountBeforeTax, 4),
            'amount_contribution' => round($contribution, 4),
        ];

        if ($extra !== null) {
            $row = array_merge($row, $extra);
        }

        return $row;
    }

    private function exclusionReason(object $txn, array $settings): ?string
    {
        // Always exclude franchise supply intercompany invoices from royalty / marketing basis.
        if (TransactionPurpose::isFranchiseSupply($txn)) {
            return 'franchise_supply';
        }

        if (! empty($settings['exclude_cancelled']) && ! Transaction::isFinalizedStatus($txn->status ?? null)) {
            return 'not_finalized';
        }

        if (! empty($settings['exclude_internal_consumption'])) {
            $purpose = (string) ($txn->purpose ?? '');
            if ($purpose !== '' && in_array($purpose, TransactionPurpose::internalAliases(), true)) {
                return 'internal_consumption';
            }
        }

        $channels = $settings['excluded_channels'] ?? [];
        if (is_array($channels) && $channels !== [] && isset($txn->channel) && in_array($txn->channel, $channels, true)) {
            return 'excluded_channel';
        }

        return null;
    }
}
