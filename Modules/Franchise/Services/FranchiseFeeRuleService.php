<?php

namespace Modules\Franchise\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Franchise\Models\FranchiseFeeRule;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchiseFeeTypes;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class FranchiseFeeRuleService
{
    public function __construct(
        private readonly FranchiseAuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload, ?object $actor = null): FranchiseFeeRule
    {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $data = $this->validatePayload($payload);

        return DB::transaction(function () use ($data, $actor) {
            $rule = FranchiseFeeRule::create(array_merge($data, [
                'created_by' => $actor->id ?? null,
                'updated_by' => $actor->id ?? null,
            ]));

            $this->audit->record(
                entityType: 'franchise_fee_rules',
                event: FranchiseAuditEvents::CREATED,
                entityId: $rule->id,
                newValues: $rule->toSnapshot(),
                franchiseId: (int) $rule->franchise_company_id,
                contractId: $rule->contract_id ? (int) $rule->contract_id : null,
                effectiveAt: $rule->effective_from,
            );

            return $rule;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(FranchiseFeeRule $rule, array $payload, ?object $actor = null): FranchiseFeeRule
    {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $data = $this->validatePayload($payload, $rule->id);
        $before = $rule->toSnapshot();

        return DB::transaction(function () use ($rule, $data, $actor, $before) {
            $rule->fill(array_merge($data, ['updated_by' => $actor->id ?? null]));
            $rule->save();

            [$old, $new] = FranchiseAuditLogger::changedOnly($before, $rule->fresh()->toSnapshot());
            if ($old !== []) {
                $this->audit->record(
                    entityType: 'franchise_fee_rules',
                    event: FranchiseAuditEvents::UPDATED,
                    entityId: $rule->id,
                    oldValues: $old,
                    newValues: $new,
                    franchiseId: (int) $rule->franchise_company_id,
                    contractId: $rule->contract_id ? (int) $rule->contract_id : null,
                    effectiveAt: $rule->effective_from,
                );
            }

            return $rule->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function validatePayload(array $payload, ?int $ignoreId = null): array
    {
        $feeType = (string) ($payload['fee_type'] ?? '');
        $method = (string) ($payload['calc_method'] ?? '');
        $scope = (string) ($payload['scope'] ?? FranchiseFeeTypes::SCOPE_PER_ESTABLISHMENT);

        if (! in_array($feeType, FranchiseFeeTypes::types(), true)) {
            throw ValidationException::withMessages(['fee_type' => __('franchise::lang.fee_invalid_type')]);
        }
        if (! in_array($method, FranchiseFeeTypes::methods(), true)) {
            throw ValidationException::withMessages(['calc_method' => __('franchise::lang.fee_invalid_method')]);
        }
        if (! in_array($scope, FranchiseFeeTypes::scopes(), true)) {
            throw ValidationException::withMessages(['scope' => __('franchise::lang.fee_invalid_scope')]);
        }
        if (empty($payload['franchise_company_id']) || empty($payload['effective_from'])) {
            throw ValidationException::withMessages(['effective_from' => __('franchise::lang.fee_rule_required_fields')]);
        }

        return [
            'franchise_company_id' => (int) $payload['franchise_company_id'],
            'contract_id' => $payload['contract_id'] ?? null,
            'fee_type' => $feeType,
            'calc_method' => $method,
            'percentage' => $payload['percentage'] ?? null,
            'fixed_amount' => $payload['fixed_amount'] ?? null,
            'minimum_amount' => $payload['minimum_amount'] ?? null,
            'tiers' => $payload['tiers'] ?? null,
            'scope' => $scope,
            'effective_from' => $payload['effective_from'],
            'effective_to' => $payload['effective_to'] ?? null,
            'waiver_from' => $payload['waiver_from'] ?? null,
            'waiver_to' => $payload['waiver_to'] ?? null,
            'waiver_percent' => $payload['waiver_percent'] ?? null,
            'temporary_discount_from' => $payload['temporary_discount_from'] ?? null,
            'temporary_discount_to' => $payload['temporary_discount_to'] ?? null,
            'temporary_discount_percent' => $payload['temporary_discount_percent'] ?? null,
            'is_active' => (bool) ($payload['is_active'] ?? true),
            'notes' => $payload['notes'] ?? null,
            'sales_basis_overrides' => $payload['sales_basis_overrides'] ?? null,
            'grantor_account_id' => $payload['grantor_account_id'] ?? null,
            'franchisee_account_id' => $payload['franchisee_account_id'] ?? null,
        ];
    }

    private function assertGrantor(?object $actor): void
    {
        if (FranchiseDataAccess::isFranchisee($actor)) {
            throw new HttpException(403, __('franchise::lang.fee_grantor_only'));
        }
    }
}
