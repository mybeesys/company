<?php

declare(strict_types=1);

namespace Modules\Franchise\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Franchise\Models\FranchiseContract;
use Modules\Franchise\Models\FranchiseFeeAccrual;
use Modules\Franchise\Models\FranchiseFeeRule;
use Modules\Franchise\Support\FranchiseContractFeeConfig;
use Modules\Franchise\Support\FranchiseFeeTypes;

/**
 * Syncs live franchise_fee_rules from contract fee UI.
 * Never mutates past accruals / rule_snapshot / fee_amount.
 */
final class FranchiseFeeRuleSyncFromContract
{
    public function __construct(
        private readonly FranchiseFeeRuleService $rules,
    ) {}

    /**
     * @param  array<string, array<string, mixed>>  $feesByType  normalized via FranchiseContractFeeConfig
     * @return array<string, array{action:string, rule_id:?int}>
     */
    public function sync(FranchiseContract $contract, array $feesByType, ?object $actor = null): array
    {
        if ($feesByType === []) {
            return [];
        }

        $result = [];
        foreach ($feesByType as $type => $cfg) {
            if (! in_array($type, FranchiseFeeTypes::types(), true)) {
                continue;
            }
            if (empty($cfg['enabled'])) {
                $result[$type] = $this->deactivateType($contract, $type, $actor);
                continue;
            }
            $this->assertEnabledConfig($type, $cfg);
            $result[$type] = $this->upsertEnabled($contract, $type, $cfg, $actor);
        }

        return $result;
    }

    /**
     * Align active linked rules' effective_to when a contract is extended.
     */
    public function alignEffectiveTo(FranchiseContract $contract, ?object $actor = null): void
    {
        $end = optional($contract->end_date)->format('Y-m-d');
        if (! $end) {
            return;
        }

        $rules = FranchiseFeeRule::query()
            ->where('contract_id', $contract->id)
            ->where('is_active', true)
            ->get();

        foreach ($rules as $rule) {
            $this->rules->update($rule, array_merge($this->ruleToPayload($rule), [
                'effective_to' => $end,
            ]), $actor);
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function describeForContract(FranchiseContract $contract): array
    {
        $out = [];
        foreach (FranchiseFeeTypes::types() as $type) {
            $rule = FranchiseFeeRule::query()
                ->where('contract_id', $contract->id)
                ->where('fee_type', $type)
                ->where('is_active', true)
                ->orderByDesc('id')
                ->first();

            if (! $rule) {
                $out[$type] = [
                    'enabled' => false,
                    'calc_method' => FranchiseFeeTypes::METHOD_PERCENTAGE,
                    'percentage' => null,
                    'fixed_amount' => null,
                    'minimum_amount' => null,
                    'tiers' => null,
                    'scope' => FranchiseFeeTypes::SCOPE_PER_ESTABLISHMENT,
                    'sales_basis_overrides' => null,
                    'rule_id' => null,
                ];
                continue;
            }

            $out[$type] = [
                'enabled' => true,
                'calc_method' => $rule->calc_method,
                'percentage' => $rule->percentage,
                'fixed_amount' => $rule->fixed_amount,
                'minimum_amount' => $rule->minimum_amount,
                'tiers' => $rule->tiers,
                'scope' => $rule->scope,
                'sales_basis_overrides' => $rule->sales_basis_overrides,
                'notes' => $rule->notes,
                'rule_id' => $rule->id,
                'effective_from' => optional($rule->effective_from)->format('Y-m-d'),
                'effective_to' => optional($rule->effective_to)->format('Y-m-d'),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array{action:string, rule_id:?int}
     */
    private function upsertEnabled(
        FranchiseContract $contract,
        string $type,
        array $cfg,
        ?object $actor,
    ): array {
        $payload = $this->buildPayload($contract, $type, $cfg);
        $existing = FranchiseFeeRule::query()
            ->where('franchise_company_id', (int) $contract->franchise_id)
            ->where('fee_type', $type)
            ->where('contract_id', $contract->id)
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();

        if (! $existing) {
            $created = $this->rules->create($payload, $actor);

            return ['action' => 'created', 'rule_id' => (int) $created->id];
        }

        $current = $this->ruleToPayload($existing);
        $proposed = $payload;
        // Ignore creator fields for equality.
        if (FranchiseContractFeeConfig::materialTermsEqual($current, $proposed)) {
            return ['action' => 'unchanged', 'rule_id' => (int) $existing->id];
        }

        if ($this->ruleHasAccruals((int) $existing->id)) {
            return DB::transaction(function () use ($existing, $payload, $actor) {
                $closeTo = Carbon::parse((string) $payload['effective_from'])->subDay()->toDateString();
                $from = optional($existing->effective_from)->format('Y-m-d') ?: $closeTo;
                if ($closeTo < $from) {
                    $closeTo = $from;
                }

                $this->rules->update($existing, array_merge($this->ruleToPayload($existing), [
                    'is_active' => false,
                    'effective_to' => $closeTo,
                ]), $actor);

                $created = $this->rules->create($payload, $actor);

                return ['action' => 'versioned', 'rule_id' => (int) $created->id];
            });
        }

        $updated = $this->rules->update($existing, $payload, $actor);

        return ['action' => 'updated', 'rule_id' => (int) $updated->id];
    }

    /**
     * @return array{action:string, rule_id:?int}
     */
    private function deactivateType(FranchiseContract $contract, string $type, ?object $actor): array
    {
        $rules = FranchiseFeeRule::query()
            ->where('franchise_company_id', (int) $contract->franchise_id)
            ->where('fee_type', $type)
            ->where('contract_id', $contract->id)
            ->where('is_active', true)
            ->get();

        if ($rules->isEmpty()) {
            return ['action' => 'disabled', 'rule_id' => null];
        }

        $lastId = null;
        foreach ($rules as $rule) {
            $to = optional($contract->end_date)->format('Y-m-d')
                ?: Carbon::yesterday()->toDateString();
            $from = optional($rule->effective_from)->format('Y-m-d');
            if ($from && $to < $from) {
                $to = $from;
            }
            $this->rules->update($rule, array_merge($this->ruleToPayload($rule), [
                'is_active' => false,
                'effective_to' => $to,
            ]), $actor);
            $lastId = (int) $rule->id;
        }

        return ['action' => 'disabled', 'rule_id' => $lastId];
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array<string, mixed>
     */
    private function buildPayload(FranchiseContract $contract, string $type, array $cfg): array
    {
        $from = optional($contract->start_date)->format('Y-m-d') ?: now()->toDateString();
        $to = optional($contract->end_date)->format('Y-m-d');

        return [
            'franchise_company_id' => (int) $contract->franchise_id,
            'contract_id' => (int) $contract->id,
            'fee_type' => $type,
            'calc_method' => $cfg['calc_method'],
            'percentage' => $cfg['percentage'],
            'fixed_amount' => $cfg['fixed_amount'],
            'minimum_amount' => $cfg['minimum_amount'],
            'tiers' => $cfg['tiers'],
            'scope' => $cfg['scope'] ?? FranchiseFeeTypes::SCOPE_PER_ESTABLISHMENT,
            'effective_from' => $from,
            'effective_to' => $to,
            'is_active' => true,
            'notes' => $cfg['notes'] ?? null,
            'sales_basis_overrides' => $cfg['sales_basis_overrides'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ruleToPayload(FranchiseFeeRule $rule): array
    {
        return [
            'franchise_company_id' => (int) $rule->franchise_company_id,
            'contract_id' => $rule->contract_id ? (int) $rule->contract_id : null,
            'fee_type' => $rule->fee_type,
            'calc_method' => $rule->calc_method,
            'percentage' => $rule->percentage,
            'fixed_amount' => $rule->fixed_amount,
            'minimum_amount' => $rule->minimum_amount,
            'tiers' => $rule->tiers,
            'scope' => $rule->scope,
            'effective_from' => optional($rule->effective_from)->format('Y-m-d'),
            'effective_to' => optional($rule->effective_to)->format('Y-m-d'),
            'waiver_from' => optional($rule->waiver_from)->format('Y-m-d'),
            'waiver_to' => optional($rule->waiver_to)->format('Y-m-d'),
            'waiver_percent' => $rule->waiver_percent,
            'temporary_discount_from' => optional($rule->temporary_discount_from)->format('Y-m-d'),
            'temporary_discount_to' => optional($rule->temporary_discount_to)->format('Y-m-d'),
            'temporary_discount_percent' => $rule->temporary_discount_percent,
            'is_active' => (bool) $rule->is_active,
            'notes' => $rule->notes,
            'sales_basis_overrides' => $rule->sales_basis_overrides,
            'grantor_account_id' => $rule->grantor_account_id,
            'franchisee_account_id' => $rule->franchisee_account_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $cfg
     */
    private function assertEnabledConfig(string $type, array $cfg): void
    {
        $method = (string) ($cfg['calc_method'] ?? '');
        $messages = [];

        if ($method === FranchiseFeeTypes::METHOD_PERCENTAGE
            || $method === FranchiseFeeTypes::METHOD_PERCENTAGE_WITH_MINIMUM) {
            if ($cfg['percentage'] === null) {
                $messages["fees.$type.percentage"] = __('franchise::lang.contract_fee_percentage_required', [
                    'type' => __('franchise::lang.fee_type_'.$type),
                ]);
            }
        }
        if ($method === FranchiseFeeTypes::METHOD_FIXED && $cfg['fixed_amount'] === null) {
            $messages["fees.$type.fixed_amount"] = __('franchise::lang.contract_fee_fixed_required', [
                'type' => __('franchise::lang.fee_type_'.$type),
            ]);
        }
        if ($method === FranchiseFeeTypes::METHOD_PERCENTAGE_WITH_MINIMUM && $cfg['minimum_amount'] === null) {
            $messages["fees.$type.minimum_amount"] = __('franchise::lang.contract_fee_minimum_required', [
                'type' => __('franchise::lang.fee_type_'.$type),
            ]);
        }
        if ($method === FranchiseFeeTypes::METHOD_TIERED && empty($cfg['tiers'])) {
            $messages["fees.$type.tiers"] = __('franchise::lang.contract_fee_tiers_required', [
                'type' => __('franchise::lang.fee_type_'.$type),
            ]);
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    private function ruleHasAccruals(int $ruleId): bool
    {
        try {
            return FranchiseFeeAccrual::query()->where('fee_rule_id', $ruleId)->exists();
        } catch (\Throwable) {
            return false;
        }
    }
}
