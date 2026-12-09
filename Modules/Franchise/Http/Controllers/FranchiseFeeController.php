<?php

namespace Modules\Franchise\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Models\FranchiseFeeAccrual;
use Modules\Franchise\Models\FranchiseFeeRule;
use Modules\Franchise\Services\FranchiseFeeAccrualService;
use Modules\Franchise\Services\FranchiseFeeRuleService;
use Modules\Franchise\Services\FranchiseIdempotency;
use Modules\Franchise\Support\FranchiseAccess;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchiseFeeSettings;
use Modules\Franchise\Support\FranchisePermissions;

class FranchiseFeeController extends Controller
{
    public function __construct(
        private readonly FranchiseFeeRuleService $rules,
        private readonly FranchiseFeeAccrualService $accruals,
        private readonly FranchiseIdempotency $idempotency,
    ) {}

    public function index(Request $request)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Fees', 'show'));

        $isGrantor = ! FranchiseDataAccess::isFranchisee();
        $companies = $this->companiesForSelect();

        if (! $request->ajax() && ! $request->wantsJson()) {
            return view('franchise::fees.index', [
                'companies' => $companies,
                'isGrantor' => $isGrantor,
            ]);
        }

        $accrualQuery = FranchiseFeeAccrual::query()
            ->with(['company:id,name_ar,name_en', 'establishment:id,name,name_en'])
            ->latest('id');
        // Contract is the single source of truth for rates — only show rules linked to a contract.
        $ruleQuery = FranchiseFeeRule::query()
            ->whereNotNull('contract_id')
            ->with(['company:id,name_ar,name_en', 'contract:id,franchise_id,start_date,end_date,status'])
            ->latest('id');

        if (FranchiseDataAccess::isFranchisee()) {
            $fid = (int) auth()->user()->franchise_id;
            $accrualQuery->where('franchise_company_id', $fid);
            $ruleQuery->where('franchise_company_id', $fid);
        } elseif ($request->filled('franchise_company_id')) {
            $fid = (int) $request->franchise_company_id;
            $accrualQuery->where('franchise_company_id', $fid);
            $ruleQuery->where('franchise_company_id', $fid);
        }

        if ($request->filled('fee_type')) {
            $accrualQuery->where('fee_type', $request->fee_type);
            $ruleQuery->where('fee_type', $request->fee_type);
        }

        if ($request->filled('status')) {
            $accrualQuery->where('status', $request->status);
        }

        return response()->json([
            'accruals' => $accrualQuery->paginate((int) $request->get('per_page', 20)),
            'rules' => $ruleQuery->limit(100)->get(),
            'companies' => $companies,
            'is_grantor' => $isGrantor,
            'settings' => FranchiseFeeSettings::for(
                $request->filled('franchise_company_id')
                    ? (int) $request->franchise_company_id
                    : (FranchiseDataAccess::isFranchisee() ? (int) auth()->user()->franchise_id : null)
            ),
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, FranchiseCompanies>
     */
    private function companiesForSelect()
    {
        $query = FranchiseCompanies::query()
            ->orderBy('name_ar')
            ->select(['id', 'name_ar', 'name_en']);
        FranchiseDataAccess::constrainCompanyColumn($query, 'id');

        return $query->get();
    }

    public function showAccrual($id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Fees', 'show'));

        $accrual = FranchiseFeeAccrual::with(['salesLines', 'adjustments', 'company', 'rule'])->findOrFail($id);
        $this->assertAccrualAccess($accrual);

        return response()->json([
            'data' => $accrual,
            'drilldown' => [
                'included' => $accrual->salesLines->where('inclusion', 'included')->values(),
                'excluded' => $accrual->salesLines->where('inclusion', 'excluded')->values(),
            ],
            'rule_snapshot' => $accrual->rule_snapshot,
        ]);
    }

    public function storeRule(Request $request)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Fees', 'create'));
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');

        $data = $this->validatedRule($request);

        return $this->idempotency->run(
            $request,
            'franchise.fee_rule.create',
            function () use ($data) {
                $rule = $this->rules->create($data);

                return [201, [
                    'success' => true,
                    'message' => __('franchise::lang.fee_rule_saved'),
                    'data' => $rule,
                ]];
            },
            (int) $data['franchise_company_id'],
        );
    }

    public function updateRule(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Fees', 'update'));

        $rule = FranchiseFeeRule::findOrFail($id);
        if (FranchiseDataAccess::isFranchisee()) {
            abort(403, __('franchise::lang.fee_grantor_only'));
        }

        $data = $this->validatedRule($request);

        return $this->idempotency->run(
            $request,
            'franchise.fee_rule.update.'.$rule->id,
            function () use ($rule, $data) {
                $fresh = $this->rules->update($rule, $data);

                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.fee_rule_saved'),
                    'data' => $fresh,
                ]];
            },
            (int) $rule->franchise_company_id,
        );
    }

    public function calculate(Request $request)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Fees', 'create'));
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');

        $data = $request->validate([
            'franchise_company_id' => 'required|exists:franchise_companies,id',
            'fee_type' => 'required|in:royalty,marketing',
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'fee_rule_id' => 'nullable|integer|exists:franchise_fee_rules,id',
        ]);

        return $this->idempotency->run(
            $request,
            'franchise.fee.calculate',
            function () use ($data) {
                $rows = $this->accruals->calculatePeriod(
                    (int) $data['franchise_company_id'],
                    $data['fee_type'],
                    $data['period_start'],
                    $data['period_end'],
                    isset($data['fee_rule_id']) ? (int) $data['fee_rule_id'] : null,
                );

                return [201, [
                    'success' => true,
                    'message' => __('franchise::lang.fee_calculated'),
                    'data' => $rows,
                ]];
            },
            (int) $data['franchise_company_id'],
        );
    }

    public function submit(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Fees', 'update'));
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');
        $accrual = FranchiseFeeAccrual::findOrFail($id);
        $this->assertAccrualAccess($accrual);

        return $this->idempotency->run(
            $request,
            'franchise.fee.submit.'.$accrual->id,
            function () use ($accrual) {
                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.fee_pending_review'),
                    'data' => $this->accruals->submitForReview($accrual),
                ]];
            },
            (int) $accrual->franchise_company_id,
        );
    }

    public function approve(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Fees', 'update'));
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');
        $accrual = FranchiseFeeAccrual::findOrFail($id);
        $this->assertAccrualAccess($accrual);

        return $this->idempotency->run(
            $request,
            'franchise.fee.approve.'.$accrual->id,
            function () use ($accrual) {
                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.fee_approved'),
                    'data' => $this->accruals->approve($accrual),
                ]];
            },
            (int) $accrual->franchise_company_id,
        );
    }

    public function cancel(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Fees', 'delete'));
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');
        $accrual = FranchiseFeeAccrual::findOrFail($id);
        $this->assertAccrualAccess($accrual);
        $data = $request->validate(['reason' => 'nullable|string|max:500']);

        return $this->idempotency->run(
            $request,
            'franchise.fee.cancel.'.$accrual->id,
            function () use ($accrual, $data) {
                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.fee_cancelled'),
                    'data' => $this->accruals->cancel($accrual, $data['reason'] ?? null),
                ]];
            },
            (int) $accrual->franchise_company_id,
        );
    }

    public function adjust(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Fees', 'update'));
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');
        $accrual = FranchiseFeeAccrual::findOrFail($id);
        $this->assertAccrualAccess($accrual);

        $data = $request->validate([
            'adjustment_type' => 'required|in:adjustment,credit_note,debit_note',
            'amount' => 'required|numeric',
            'reason' => 'required|string|max:1000',
        ]);

        return $this->idempotency->run(
            $request,
            'franchise.fee.adjust.'.$accrual->id,
            function () use ($accrual, $data) {
                $adj = $this->accruals->addAdjustment(
                    $accrual,
                    $data['adjustment_type'],
                    (float) $data['amount'],
                    $data['reason'],
                );

                return [201, [
                    'success' => true,
                    'message' => __('franchise::lang.fee_adjustment_saved'),
                    'data' => $adj,
                    'accrual' => $accrual->fresh(['adjustments']),
                ]];
            },
            (int) $accrual->franchise_company_id,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedRule(Request $request): array
    {
        return $request->validate([
            'franchise_company_id' => 'required|exists:franchise_companies,id',
            'contract_id' => 'nullable|integer|exists:franchise_contracts,id',
            'fee_type' => 'required|in:royalty,marketing',
            'calc_method' => 'required|in:percentage,fixed,percentage_with_minimum,tiered',
            'percentage' => 'nullable|numeric|min:0',
            'fixed_amount' => 'nullable|numeric|min:0',
            'minimum_amount' => 'nullable|numeric|min:0',
            'tiers' => 'nullable|array',
            'scope' => 'required|in:per_establishment,franchisee_aggregate',
            'effective_from' => 'required|date',
            'effective_to' => 'nullable|date|after_or_equal:effective_from',
            'waiver_from' => 'nullable|date',
            'waiver_to' => 'nullable|date',
            'waiver_percent' => 'nullable|numeric|min:0|max:100',
            'temporary_discount_from' => 'nullable|date',
            'temporary_discount_to' => 'nullable|date',
            'temporary_discount_percent' => 'nullable|numeric|min:0|max:100',
            'is_active' => 'sometimes|boolean',
            'notes' => 'nullable|string',
            'sales_basis_overrides' => 'nullable|array',
            'grantor_account_id' => 'nullable|integer',
            'franchisee_account_id' => 'nullable|integer',
        ]);
    }

    private function assertAccrualAccess(FranchiseFeeAccrual $accrual): void
    {
        if (FranchiseDataAccess::isFranchisee()
            && (int) auth()->user()->franchise_id !== (int) $accrual->franchise_company_id) {
            abort(403, __('franchise::lang.franchise_establishment_forbidden'));
        }
    }
}
