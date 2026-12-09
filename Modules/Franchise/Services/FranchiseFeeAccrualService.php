<?php

namespace Modules\Franchise\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Models\FranchiseFeeAccrual;
use Modules\Franchise\Models\FranchiseFeeAccrualSale;
use Modules\Franchise\Models\FranchiseFeeAdjustment;
use Modules\Franchise\Models\FranchiseFeeRule;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchiseFeeSettings;
use Modules\Franchise\Support\FranchiseFeeStatuses;
use Modules\Franchise\Support\FranchiseFeeTypes;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Isolated monthly royalty / marketing fee engine.
 * Does not mutate POS, purchases, supply orders, or franchise_contracts.reality_fees.
 */
final class FranchiseFeeAccrualService
{
    public function __construct(
        private readonly FranchiseFeeCalculator $calculator,
        private readonly FranchiseFeeSalesBasisService $salesBasis,
        private readonly FranchiseAuditLogger $audit,
    ) {}

    /**
     * Run monthly calculation for one fee type under one company.
     *
     * @return list<FranchiseFeeAccrual>
     */
    public function calculatePeriod(
        int $franchiseCompanyId,
        string $feeType,
        Carbon|string $periodStart,
        Carbon|string $periodEnd,
        ?int $ruleId = null,
        ?object $actor = null,
    ): array {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $this->assertFeeType($feeType);

        $start = Carbon::parse($periodStart)->startOfDay();
        $end = Carbon::parse($periodEnd)->endOfDay();
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['period_end' => __('franchise::lang.fee_invalid_period')]);
        }

        $rule = $this->resolveRule($franchiseCompanyId, $feeType, $start, $ruleId);
        $settings = array_merge(
            FranchiseFeeSettings::for($franchiseCompanyId),
            is_array($rule->sales_basis_overrides) ? $rule->sales_basis_overrides : []
        );

        $establishments = Establishment::withoutGlobalScope('excludeFranchise')
            ->where('franchise_id', $franchiseCompanyId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($establishments === []) {
            throw ValidationException::withMessages(['franchise_company_id' => __('franchise::lang.fee_no_establishments')]);
        }

        $targets = $rule->scope === FranchiseFeeTypes::SCOPE_FRANCHISEE_AGGREGATE
            ? [0 => $establishments]
            : collect($establishments)->mapWithKeys(fn ($id) => [$id => [$id]])->all();

        $created = [];

        DB::transaction(function () use ($targets, $franchiseCompanyId, $feeType, $start, $end, $rule, $settings, $actor, &$created) {
            foreach ($targets as $establishmentId => $estIds) {
                $dedupe = FranchiseFeeAccrual::makeDedupeKey(
                    $franchiseCompanyId,
                    $feeType,
                    (int) $establishmentId,
                    $start->toDateString(),
                    $end->toDateString()
                );

                if (FranchiseFeeAccrual::query()->where('dedupe_key', $dedupe)->exists()) {
                    throw new HttpException(422, __('franchise::lang.fee_period_already_calculated'));
                }

                $basis = $this->salesBasis->collect($estIds, $start, $end, $settings);
                $calc = $this->calculator->calculate(
                    (float) $basis['sales_basis_amount'],
                    $rule->toSnapshot($settings),
                    $start
                );

                $accrual = FranchiseFeeAccrual::create([
                    'reference_no' => $this->nextReferenceNo($feeType),
                    'franchise_company_id' => $franchiseCompanyId,
                    'contract_id' => $rule->contract_id,
                    'fee_rule_id' => $rule->id,
                    'fee_type' => $feeType,
                    'establishment_id' => (int) $establishmentId,
                    'period_start' => $start->toDateString(),
                    'period_end' => $end->toDateString(),
                    'status' => FranchiseFeeStatuses::CALCULATED,
                    'sales_basis_amount' => $basis['sales_basis_amount'],
                    'fee_amount' => $calc['fee_amount'],
                    'adjustment_total' => 0,
                    'net_amount' => $calc['fee_amount'],
                    'rule_snapshot' => array_merge($rule->toSnapshot($settings), ['calc_meta' => $calc]),
                    'sales_summary' => $basis['summary'],
                    'billing_status' => 'none',
                    'calculated_at' => now(),
                    'calculated_by' => $actor->id ?? null,
                    'dedupe_key' => $dedupe,
                ]);

                $this->persistSalesLines($accrual, array_merge($basis['included'], $basis['excluded']));

                $this->audit->record(
                    entityType: 'franchise_fee_accruals',
                    event: FranchiseAuditEvents::FEE_CALCULATED,
                    entityId: $accrual->id,
                    newValues: [
                        'reference_no' => $accrual->reference_no,
                        'fee_type' => $feeType,
                        'sales_basis_amount' => $accrual->sales_basis_amount,
                        'fee_amount' => $accrual->fee_amount,
                        'period_start' => $accrual->period_start?->format('Y-m-d'),
                        'period_end' => $accrual->period_end?->format('Y-m-d'),
                        'establishment_id' => $accrual->establishment_id,
                        'rule_snapshot' => $accrual->rule_snapshot,
                    ],
                    franchiseId: $franchiseCompanyId,
                    establishmentId: $establishmentId > 0 ? $establishmentId : null,
                );

                $created[] = $accrual->fresh(['salesLines', 'adjustments']);
            }
        });

        return $created;
    }

    public function submitForReview(FranchiseFeeAccrual $accrual, ?object $actor = null): FranchiseFeeAccrual
    {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $this->assertCompanyAccess($accrual, $actor);

        return $this->transition($accrual, FranchiseFeeStatuses::PENDING_REVIEW, $actor, function (FranchiseFeeAccrual $a) use ($actor) {
            $a->submitted_at = now();
            $a->submitted_by = $actor->id ?? null;
            if (($a->rule_snapshot['settings']['fee_posting_mode'] ?? null) === FranchiseFeeSettings::POSTING_DRAFT_PENDING_REVIEW) {
                $a->billing_status = 'draft_pending';
            }
        });
    }

    public function approve(FranchiseFeeAccrual $accrual, ?object $actor = null): FranchiseFeeAccrual
    {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $this->assertCompanyAccess($accrual, $actor);

        return $this->transition($accrual, FranchiseFeeStatuses::APPROVED, $actor, function (FranchiseFeeAccrual $a) use ($actor) {
            $a->approved_at = now();
            $a->approved_by = $actor->id ?? null;
        });
    }

    public function markInvoiced(FranchiseFeeAccrual $accrual, ?object $actor = null): FranchiseFeeAccrual
    {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $this->assertCompanyAccess($accrual, $actor);

        return $this->transition($accrual, FranchiseFeeStatuses::INVOICED, $actor, function (FranchiseFeeAccrual $a) {
            $a->invoiced_at = now();
            $a->billing_status = 'linked';
        });
    }

    public function markPaid(FranchiseFeeAccrual $accrual, ?object $actor = null): FranchiseFeeAccrual
    {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $this->assertCompanyAccess($accrual, $actor);

        return $this->transition($accrual, FranchiseFeeStatuses::PAID, $actor, function (FranchiseFeeAccrual $a) {
            $a->paid_at = now();
        });
    }

    public function cancel(FranchiseFeeAccrual $accrual, ?string $reason = null, ?object $actor = null): FranchiseFeeAccrual
    {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $this->assertCompanyAccess($accrual, $actor);

        if (FranchiseFeeStatuses::isLocked($accrual->status)) {
            throw new HttpException(422, __('franchise::lang.fee_cannot_cancel_locked'));
        }

        return $this->transition($accrual, FranchiseFeeStatuses::CANCELLED, $actor, function (FranchiseFeeAccrual $a) use ($actor, $reason) {
            $a->cancelled_at = now();
            $a->cancelled_by = $actor->id ?? null;
            $a->cancel_reason = $reason;
            $a->dedupe_key = null; // allow recalculation of the same period
        });
    }

    /**
     * Post an adjustment / credit / debit against an approved (or later) accrual.
     * Never mutates the original fee_amount / rule_snapshot silently.
     */
    public function addAdjustment(
        FranchiseFeeAccrual $accrual,
        string $type,
        float $amount,
        string $reason,
        ?object $actor = null,
    ): FranchiseFeeAdjustment {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $this->assertCompanyAccess($accrual, $actor);

        if (! in_array($accrual->status, [
            FranchiseFeeStatuses::APPROVED,
            FranchiseFeeStatuses::INVOICED,
            FranchiseFeeStatuses::PAID,
        ], true)) {
            throw new HttpException(422, __('franchise::lang.fee_adjustment_requires_approved'));
        }

        if (! in_array($type, ['adjustment', 'credit_note', 'debit_note'], true)) {
            throw ValidationException::withMessages(['adjustment_type' => __('franchise::lang.fee_invalid_adjustment_type')]);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('franchise::lang.fee_adjustment_reason_required')]);
        }

        // Normalize signs: credit_note reduces amount owed (negative), debit_note increases (positive)
        if ($type === 'credit_note') {
            $amount = -abs($amount);
        } elseif ($type === 'debit_note') {
            $amount = abs($amount);
        }

        return DB::transaction(function () use ($accrual, $type, $amount, $reason, $actor) {
            $before = [
                'fee_amount' => $accrual->fee_amount,
                'adjustment_total' => $accrual->adjustment_total,
                'net_amount' => $accrual->net_amount,
            ];

            $adj = FranchiseFeeAdjustment::create([
                'accrual_id' => $accrual->id,
                'adjustment_type' => $type,
                'amount' => round($amount, 4),
                'reason' => $reason,
                'status' => 'approved',
                'created_by' => $actor->id ?? null,
                'approved_by' => $actor->id ?? null,
                'approved_at' => now(),
            ]);

            $accrual->adjustment_total = round((float) $accrual->adjustment_total + $amount, 4);
            $accrual->net_amount = round((float) $accrual->fee_amount + (float) $accrual->adjustment_total, 4);
            $accrual->save();

            $this->audit->record(
                entityType: 'franchise_fee_adjustments',
                event: FranchiseAuditEvents::FEE_ADJUSTED,
                entityId: $adj->id,
                oldValues: $before,
                newValues: [
                    'adjustment_id' => $adj->id,
                    'adjustment_type' => $type,
                    'amount' => $adj->amount,
                    'reason' => $reason,
                    'fee_amount' => $accrual->fee_amount, // unchanged original
                    'adjustment_total' => $accrual->adjustment_total,
                    'net_amount' => $accrual->net_amount,
                ],
                franchiseId: (int) $accrual->franchise_company_id,
                establishmentId: $accrual->establishment_id > 0 ? (int) $accrual->establishment_id : null,
            );

            return $adj;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function persistSalesLines(FranchiseFeeAccrual $accrual, array $lines): void
    {
        $now = now();
        $rows = [];
        foreach ($lines as $line) {
            $rows[] = [
                'accrual_id' => $accrual->id,
                'transaction_id' => $line['transaction_id'] ?? null,
                'establishment_id' => $line['establishment_id'] ?? null,
                'transaction_date' => $line['transaction_date'] ?? null,
                'transaction_type' => $line['transaction_type'] ?? null,
                'ref_no' => $line['ref_no'] ?? null,
                'inclusion' => $line['inclusion'] ?? 'included',
                'exclusion_reason' => $line['exclusion_reason'] ?? null,
                'amount_before_tax' => $line['amount_before_tax'] ?? 0,
                'amount_contribution' => $line['amount_contribution'] ?? 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($rows !== []) {
            foreach (array_chunk($rows, 500) as $chunk) {
                FranchiseFeeAccrualSale::query()->insert($chunk);
            }
        }
    }

    private function transition(
        FranchiseFeeAccrual $accrual,
        string $to,
        ?object $actor,
        ?callable $mutator = null,
    ): FranchiseFeeAccrual {
        if (! FranchiseFeeStatuses::canTransition($accrual->status, $to)) {
            throw new HttpException(422, __('franchise::lang.fee_invalid_transition', [
                'from' => $accrual->status,
                'to' => $to,
            ]));
        }

        $before = ['status' => $accrual->status, 'net_amount' => $accrual->net_amount];

        return DB::transaction(function () use ($accrual, $to, $actor, $mutator, $before) {
            $accrual->status = $to;
            if ($mutator) {
                $mutator($accrual);
            }
            $accrual->save();

            $this->audit->record(
                entityType: 'franchise_fee_accruals',
                event: $to === FranchiseFeeStatuses::APPROVED
                    ? FranchiseAuditEvents::FEE_APPROVED
                    : FranchiseAuditEvents::STATUS_CHANGED,
                entityId: $accrual->id,
                oldValues: $before,
                newValues: ['status' => $to, 'net_amount' => $accrual->net_amount],
                franchiseId: (int) $accrual->franchise_company_id,
                establishmentId: $accrual->establishment_id > 0 ? (int) $accrual->establishment_id : null,
                actorId: $actor->id ?? null,
            );

            return $accrual->fresh(['salesLines', 'adjustments']);
        });
    }

    private function resolveRule(int $companyId, string $feeType, Carbon $asOf, ?int $ruleId): FranchiseFeeRule
    {
        if ($ruleId) {
            $rule = FranchiseFeeRule::query()
                ->where('id', $ruleId)
                ->where('franchise_company_id', $companyId)
                ->where('fee_type', $feeType)
                ->firstOrFail();
        } else {
            $rule = FranchiseFeeRule::query()
                ->where('franchise_company_id', $companyId)
                ->where('fee_type', $feeType)
                ->where('is_active', true)
                ->whereDate('effective_from', '<=', $asOf->toDateString())
                ->where(function ($q) use ($asOf) {
                    $q->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $asOf->toDateString());
                })
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();
        }

        if (! $rule) {
            throw ValidationException::withMessages(['fee_rule' => __('franchise::lang.fee_rule_not_found')]);
        }

        return $rule;
    }

    private function nextReferenceNo(string $feeType): string
    {
        $prefix = strtoupper(substr($feeType, 0, 3)).'-'.now()->format('Ymd');
        $last = FranchiseFeeAccrual::query()
            ->where('reference_no', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('reference_no');
        $seq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $seq = (int) $m[1] + 1;
        }

        return sprintf('%s-%04d', $prefix, $seq);
    }

    private function assertFeeType(string $feeType): void
    {
        if (! in_array($feeType, FranchiseFeeTypes::types(), true)) {
            throw ValidationException::withMessages(['fee_type' => __('franchise::lang.fee_invalid_type')]);
        }
    }

    private function assertGrantor(?object $actor): void
    {
        if (FranchiseDataAccess::isFranchisee($actor)) {
            throw new HttpException(403, __('franchise::lang.fee_grantor_only'));
        }
    }

    private function assertCompanyAccess(FranchiseFeeAccrual $accrual, ?object $actor): void
    {
        if (FranchiseDataAccess::isFranchisee($actor)
            && (int) ($actor->franchise_id ?? 0) !== (int) $accrual->franchise_company_id) {
            throw new HttpException(403, __('franchise::lang.franchise_establishment_forbidden'));
        }
    }
}
