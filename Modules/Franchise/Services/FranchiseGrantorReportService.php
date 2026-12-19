<?php

namespace Modules\Franchise\Services;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Models\FranchiseContract;
use Modules\Franchise\Models\FranchiseFeeAccrual;
use Modules\Franchise\Models\FranchiseVisit;
use Modules\Franchise\Support\FranchiseFeeSettings;
use Modules\Franchise\Support\FranchiseFeeStatuses;
use Modules\Franchise\Support\FranchiseFeeTypes;
use Modules\Franchise\Support\FranchiseReportCatalog;
use Modules\Franchise\Support\FranchiseVisitResults;
use Modules\Franchise\Support\FranchiseVisitStatuses;
use Modules\Inventory\Services\InventoryCostingService;

/**
 * Grantor franchise management reports.
 *
 * Sales figures reuse the royalty sales-basis engine so network sales,
 * growth, and profitability stay reconcilable to fee accruals.
 */
final class FranchiseGrantorReportService
{
    /** @var array<string, array<string, mixed>> */
    private array $salesMemo = [];

    public function __construct(
        private readonly FranchiseFeeSalesBasisService $salesBasis,
        private readonly InventoryCostingService $costing,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function filtersFromRequest(Request $request): array
    {
        $start = $this->parseDate($request->input('start_date')) ?? now()->startOfMonth()->toDateString();
        $end = $this->parseDate($request->input('end_date')) ?? now()->toDateString();
        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        $companyId = (int) $request->input('franchise_company_id', 0);
        $establishmentId = (int) $request->input('establishment_id', 0);
        $horizon = (int) $request->input('horizon_days', 90);
        if (! in_array($horizon, [30, 60, 90, 180, 365], true)) {
            $horizon = 90;
        }

        $asOf = $this->parseDate($request->input('as_of')) ?? now()->toDateString();

        return [
            'start_date' => $start,
            'end_date' => $end,
            'franchise_company_id' => $companyId > 0 ? $companyId : null,
            'establishment_id' => $establishmentId > 0 ? $establishmentId : null,
            'horizon_days' => $horizon,
            'as_of' => $asOf,
            'include_expired' => $request->boolean('include_expired', true),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(string $report, array $filters): array
    {
        return match ($report) {
            FranchiseReportCatalog::SALES => $this->salesReport($filters),
            FranchiseReportCatalog::ROYALTY => $this->royaltyReport($filters),
            FranchiseReportCatalog::OUTSTANDING_FEES => $this->outstandingFeesReport($filters),
            FranchiseReportCatalog::FRANCHISEE_PERFORMANCE => $this->performanceReport($filters),
            FranchiseReportCatalog::BRANCH_COMPARISON => $this->branchComparisonReport($filters),
            FranchiseReportCatalog::CONTRACTS_EXPIRY => $this->contractsExpiryReport($filters),
            FranchiseReportCatalog::SALES_GROWTH => $this->salesGrowthReport($filters),
            FranchiseReportCatalog::PROFITABILITY => $this->profitabilityReport($filters),
            default => abort(404),
        };
    }

    /**
     * @return Collection<int, FranchiseCompanies>
     */
    public function companiesForSelect(): Collection
    {
        return FranchiseCompanies::query()
            ->orderBy('name_ar')
            ->get(['id', 'name_ar', 'name_en']);
    }

    /**
     * @return Collection<int, Establishment>
     */
    public function branchesForSelect(?int $companyId = null): Collection
    {
        $query = Establishment::withoutGlobalScope('excludeFranchise')
            ->where('is_franchise', 1)
            ->whereNotNull('franchise_id')
            ->where('franchise_id', '>', 0)
            ->orderBy('name');

        if ($companyId) {
            $query->where('franchise_id', $companyId);
        }

        return $query->get(['id', 'name', 'name_en', 'franchise_id']);
    }

    public function displayCompany(?FranchiseCompanies $company): string
    {
        if (! $company) {
            return '—';
        }

        return app()->getLocale() === 'ar'
            ? (string) ($company->name_ar ?: $company->name_en)
            : (string) ($company->name_en ?: $company->name_ar);
    }

    public function displayBranch(?Establishment $branch): string
    {
        if (! $branch) {
            return '—';
        }

        return app()->getLocale() === 'ar'
            ? (string) ($branch->name ?: $branch->name_en)
            : (string) ($branch->name_en ?: $branch->name);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function salesReport(array $filters): array
    {
        $snap = $this->salesSnapshot($filters);
        $rows = [];
        foreach ($snap['branches'] as $row) {
            $avg = $row['invoice_count'] > 0 ? $row['net_sales'] / $row['invoice_count'] : 0.0;
            $rows[] = [
                'franchisee' => $row['franchisee'],
                'branch' => $row['branch'],
                'invoice_count' => $row['invoice_count'],
                'return_count' => $row['return_count'],
                'gross_sales' => $row['gross_sales'],
                'returns' => $row['returns'],
                'net_sales' => $row['net_sales'],
                'avg_ticket' => round($avg, 2),
                'share' => $snap['totals']['net_sales'] > 0
                    ? round(($row['net_sales'] / $snap['totals']['net_sales']) * 100, 2)
                    : 0.0,
            ];
        }

        usort($rows, fn ($a, $b) => $b['net_sales'] <=> $a['net_sales']);

        return [
            'kpis' => [
                ['key' => 'net_sales', 'label' => 'report_kpi_net_sales', 'value' => $snap['totals']['net_sales'], 'format' => 'money'],
                ['key' => 'gross_sales', 'label' => 'report_kpi_gross_sales', 'value' => $snap['totals']['gross_sales'], 'format' => 'money'],
                ['key' => 'returns', 'label' => 'report_kpi_returns', 'value' => $snap['totals']['returns'], 'format' => 'money'],
                ['key' => 'invoice_count', 'label' => 'report_kpi_invoices', 'value' => $snap['totals']['invoice_count'], 'format' => 'number'],
                ['key' => 'avg_ticket', 'label' => 'report_kpi_avg_ticket', 'value' => $snap['totals']['invoice_count'] > 0 ? round($snap['totals']['net_sales'] / $snap['totals']['invoice_count'], 2) : 0, 'format' => 'money'],
            ],
            'columns' => [
                ['key' => 'franchisee', 'label' => 'report_col_franchisee', 'format' => 'text'],
                ['key' => 'branch', 'label' => 'report_col_branch', 'format' => 'text'],
                ['key' => 'invoice_count', 'label' => 'report_col_invoices', 'format' => 'number'],
                ['key' => 'return_count', 'label' => 'report_col_returns_count', 'format' => 'number'],
                ['key' => 'gross_sales', 'label' => 'report_col_gross_sales', 'format' => 'money'],
                ['key' => 'returns', 'label' => 'report_col_returns', 'format' => 'money'],
                ['key' => 'net_sales', 'label' => 'report_col_net_sales', 'format' => 'money'],
                ['key' => 'avg_ticket', 'label' => 'report_col_avg_ticket', 'format' => 'money'],
                ['key' => 'share', 'label' => 'report_col_share', 'format' => 'percent'],
            ],
            'rows' => $rows,
            'totals' => [
                'invoice_count' => $snap['totals']['invoice_count'],
                'return_count' => $snap['totals']['return_count'],
                'gross_sales' => $snap['totals']['gross_sales'],
                'returns' => $snap['totals']['returns'],
                'net_sales' => $snap['totals']['net_sales'],
            ],
            'notes' => ['report_note_sales_basis'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function royaltyReport(array $filters): array
    {
        $accruals = $this->accrualQuery($filters, FranchiseFeeTypes::ROYALTY)->get();
        $companies = $this->companyMap();
        $branches = $this->branchMap();
        $rows = [];
        $totals = [
            'sales_basis' => 0.0,
            'fee_amount' => 0.0,
            'adjustment_total' => 0.0,
            'net_amount' => 0.0,
            'paid_amount' => 0.0,
            'unpaid_amount' => 0.0,
        ];

        foreach ($accruals as $accrual) {
            $company = $companies->get((int) $accrual->franchise_company_id);
            $estId = (int) $accrual->establishment_id;
            $branchName = $estId > 0
                ? $this->displayBranch($branches->get($estId))
                : __('franchise::lang.fees_aggregate_branch');
            $net = (float) $accrual->net_amount;
            $basis = (float) $accrual->sales_basis_amount;
            $paid = $accrual->status === FranchiseFeeStatuses::PAID ? $net : 0.0;
            $unpaid = $accrual->status === FranchiseFeeStatuses::PAID ? 0.0 : $net;

            $rows[] = [
                'reference' => (string) $accrual->reference_no,
                'franchisee' => $this->displayCompany($company),
                'branch' => $branchName,
                'period' => $accrual->period_start?->format('Y-m-d').' → '.$accrual->period_end?->format('Y-m-d'),
                'sales_basis' => round($basis, 2),
                'fee_amount' => round((float) $accrual->fee_amount, 2),
                'adjustment_total' => round((float) $accrual->adjustment_total, 2),
                'net_amount' => round($net, 2),
                'effective_rate' => $basis > 0.0001 ? round(($net / $basis) * 100, 2) : null,
                'status' => __('franchise::lang.fees_status_'.$accrual->status),
                'status_key' => (string) $accrual->status,
            ];

            $totals['sales_basis'] += $basis;
            $totals['fee_amount'] += (float) $accrual->fee_amount;
            $totals['adjustment_total'] += (float) $accrual->adjustment_total;
            $totals['net_amount'] += $net;
            $totals['paid_amount'] += $paid;
            $totals['unpaid_amount'] += $unpaid;
        }

        foreach ($totals as $k => $v) {
            $totals[$k] = round($v, 2);
        }

        $effective = $totals['sales_basis'] > 0.0001
            ? round(($totals['net_amount'] / $totals['sales_basis']) * 100, 2)
            : 0.0;

        return [
            'kpis' => [
                ['key' => 'net_amount', 'label' => 'report_kpi_royalty_net', 'value' => $totals['net_amount'], 'format' => 'money'],
                ['key' => 'sales_basis', 'label' => 'report_kpi_sales_basis', 'value' => $totals['sales_basis'], 'format' => 'money'],
                ['key' => 'effective_rate', 'label' => 'report_kpi_effective_rate', 'value' => $effective, 'format' => 'percent'],
                ['key' => 'paid_amount', 'label' => 'report_kpi_royalty_paid', 'value' => $totals['paid_amount'], 'format' => 'money'],
                ['key' => 'unpaid_amount', 'label' => 'report_kpi_royalty_unpaid', 'value' => $totals['unpaid_amount'], 'format' => 'money'],
            ],
            'columns' => [
                ['key' => 'reference', 'label' => 'fee_reference', 'format' => 'text'],
                ['key' => 'franchisee', 'label' => 'report_col_franchisee', 'format' => 'text'],
                ['key' => 'branch', 'label' => 'report_col_branch', 'format' => 'text'],
                ['key' => 'period', 'label' => 'fee_period', 'format' => 'text'],
                ['key' => 'sales_basis', 'label' => 'fee_basis', 'format' => 'money'],
                ['key' => 'fee_amount', 'label' => 'fees_fee_amount', 'format' => 'money'],
                ['key' => 'adjustment_total', 'label' => 'fees_adjustment_total', 'format' => 'money'],
                ['key' => 'net_amount', 'label' => 'fees_net_amount', 'format' => 'money'],
                ['key' => 'effective_rate', 'label' => 'report_col_effective_rate', 'format' => 'percent'],
                ['key' => 'status', 'label' => 'fee_status', 'format' => 'text'],
            ],
            'rows' => $rows,
            'totals' => $totals,
            'notes' => ['report_note_royalty_accruals'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function outstandingFeesReport(array $filters): array
    {
        $asOf = Carbon::parse($filters['as_of'])->startOfDay();
        $query = FranchiseFeeAccrual::query()
            ->whereNotIn('status', [FranchiseFeeStatuses::PAID, FranchiseFeeStatuses::CANCELLED])
            ->orderBy('period_end')
            ->orderBy('id');

        if (! empty($filters['franchise_company_id'])) {
            $query->where('franchise_company_id', (int) $filters['franchise_company_id']);
        }
        if (! empty($filters['establishment_id'])) {
            $estId = (int) $filters['establishment_id'];
            $query->where(function ($q) use ($estId) {
                $q->where('establishment_id', $estId)->orWhere('establishment_id', 0);
            });
        }

        $accruals = $query->get();
        $companies = $this->companyMap();
        $branches = $this->branchMap();
        $buckets = ['current' => 0.0, 'd31_60' => 0.0, 'd61_90' => 0.0, 'd90_plus' => 0.0];
        $rows = [];
        $total = 0.0;

        foreach ($accruals as $accrual) {
            $net = round((float) $accrual->net_amount, 2);
            $periodEnd = Carbon::parse($accrual->period_end)->startOfDay();
            $days = $periodEnd->greaterThanOrEqualTo($asOf) ? 0 : (int) $periodEnd->diffInDays($asOf);
            $bucket = $this->ageBucket($days);
            $buckets[$bucket] += $net;
            $total += $net;
            $estId = (int) $accrual->establishment_id;

            $rows[] = [
                'reference' => (string) $accrual->reference_no,
                'franchisee' => $this->displayCompany($companies->get((int) $accrual->franchise_company_id)),
                'branch' => $estId > 0 ? $this->displayBranch($branches->get($estId)) : __('franchise::lang.fees_aggregate_branch'),
                'fee_type' => __('franchise::lang.fee_type_'.$accrual->fee_type),
                'period' => $accrual->period_start?->format('Y-m-d').' → '.$accrual->period_end?->format('Y-m-d'),
                'net_amount' => $net,
                'days_outstanding' => $days,
                'bucket' => __('franchise::lang.report_age_'.$bucket),
                'status' => __('franchise::lang.fees_status_'.$accrual->status),
            ];
        }

        foreach ($buckets as $k => $v) {
            $buckets[$k] = round($v, 2);
        }

        return [
            'kpis' => [
                ['key' => 'total', 'label' => 'report_kpi_outstanding_total', 'value' => round($total, 2), 'format' => 'money'],
                ['key' => 'current', 'label' => 'report_age_current', 'value' => $buckets['current'], 'format' => 'money'],
                ['key' => 'd31_60', 'label' => 'report_age_d31_60', 'value' => $buckets['d31_60'], 'format' => 'money'],
                ['key' => 'd61_90', 'label' => 'report_age_d61_90', 'value' => $buckets['d61_90'], 'format' => 'money'],
                ['key' => 'd90_plus', 'label' => 'report_age_d90_plus', 'value' => $buckets['d90_plus'], 'format' => 'money'],
            ],
            'columns' => [
                ['key' => 'reference', 'label' => 'fee_reference', 'format' => 'text'],
                ['key' => 'franchisee', 'label' => 'report_col_franchisee', 'format' => 'text'],
                ['key' => 'branch', 'label' => 'report_col_branch', 'format' => 'text'],
                ['key' => 'fee_type', 'label' => 'fee_type', 'format' => 'text'],
                ['key' => 'period', 'label' => 'fee_period', 'format' => 'text'],
                ['key' => 'net_amount', 'label' => 'fees_net_amount', 'format' => 'money'],
                ['key' => 'days_outstanding', 'label' => 'report_col_days_outstanding', 'format' => 'number'],
                ['key' => 'bucket', 'label' => 'report_col_age_bucket', 'format' => 'text'],
                ['key' => 'status', 'label' => 'fee_status', 'format' => 'text'],
            ],
            'rows' => $rows,
            'totals' => ['net_amount' => round($total, 2)],
            'notes' => ['report_note_outstanding_fees'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function performanceReport(array $filters): array
    {
        $current = $this->salesSnapshot($filters);
        $priorFilters = $this->priorPeriodFilters($filters);
        $prior = $this->salesSnapshot($priorFilters);
        $fees = $this->feeTotalsByCompany($filters);
        $outstanding = $this->outstandingByCompany();
        $visits = $this->visitComplianceByCompany($filters);
        $branchCounts = $this->branchCountByCompany($filters);

        $priorByCompany = [];
        foreach ($prior['companies'] as $row) {
            $priorByCompany[$row['company_id']] = $row['net_sales'];
        }

        $rows = [];
        foreach ($current['companies'] as $row) {
            $cid = $row['company_id'];
            $priorSales = (float) ($priorByCompany[$cid] ?? 0);
            $growth = $this->growthPercent($row['net_sales'], $priorSales);
            $royalty = (float) ($fees[$cid]['royalty'] ?? 0);
            $marketing = (float) ($fees[$cid]['marketing'] ?? 0);
            $due = (float) ($outstanding[$cid] ?? 0);
            $compliance = $visits[$cid] ?? null;
            $rows[] = [
                'franchisee' => $row['franchisee'],
                'branch_count' => (int) ($branchCounts[$cid] ?? 0),
                'net_sales' => $row['net_sales'],
                'prior_sales' => round($priorSales, 2),
                'growth' => $growth,
                'royalty' => round($royalty, 2),
                'marketing' => round($marketing, 2),
                'royalty_yield' => $row['net_sales'] > 0.0001 ? round(($royalty / $row['net_sales']) * 100, 2) : null,
                'outstanding' => round($due, 2),
                'visit_compliance' => $compliance,
                'invoice_count' => $row['invoice_count'],
            ];
        }

        usort($rows, fn ($a, $b) => $b['net_sales'] <=> $a['net_sales']);
        $rank = 1;
        foreach ($rows as &$row) {
            $row['rank'] = $rank++;
        }
        unset($row);

        $totalSales = $current['totals']['net_sales'];
        $priorTotal = $prior['totals']['net_sales'];

        return [
            'kpis' => [
                ['key' => 'franchisees', 'label' => 'report_kpi_franchisees', 'value' => count($rows), 'format' => 'number'],
                ['key' => 'net_sales', 'label' => 'report_kpi_net_sales', 'value' => $totalSales, 'format' => 'money'],
                ['key' => 'growth', 'label' => 'report_kpi_growth', 'value' => $this->growthPercent($totalSales, $priorTotal), 'format' => 'percent'],
                ['key' => 'outstanding', 'label' => 'report_kpi_outstanding_total', 'value' => round(array_sum($outstanding), 2), 'format' => 'money'],
            ],
            'columns' => [
                ['key' => 'rank', 'label' => 'report_col_rank', 'format' => 'number'],
                ['key' => 'franchisee', 'label' => 'report_col_franchisee', 'format' => 'text'],
                ['key' => 'branch_count', 'label' => 'report_col_branches', 'format' => 'number'],
                ['key' => 'net_sales', 'label' => 'report_col_net_sales', 'format' => 'money'],
                ['key' => 'prior_sales', 'label' => 'report_col_prior_sales', 'format' => 'money'],
                ['key' => 'growth', 'label' => 'report_col_growth', 'format' => 'percent'],
                ['key' => 'invoice_count', 'label' => 'report_col_invoices', 'format' => 'number'],
                ['key' => 'royalty', 'label' => 'fee_type_royalty', 'format' => 'money'],
                ['key' => 'marketing', 'label' => 'fee_type_marketing', 'format' => 'money'],
                ['key' => 'royalty_yield', 'label' => 'report_col_royalty_yield', 'format' => 'percent'],
                ['key' => 'outstanding', 'label' => 'report_col_outstanding', 'format' => 'money'],
                ['key' => 'visit_compliance', 'label' => 'report_col_visit_compliance', 'format' => 'percent'],
            ],
            'rows' => $rows,
            'totals' => [
                'net_sales' => $totalSales,
                'prior_sales' => $priorTotal,
                'royalty' => round(array_sum(array_column($rows, 'royalty')), 2),
                'marketing' => round(array_sum(array_column($rows, 'marketing')), 2),
                'outstanding' => round(array_sum(array_column($rows, 'outstanding')), 2),
            ],
            'notes' => ['report_note_performance', 'report_note_prior_period'],
            'prior_period' => ['start' => $priorFilters['start_date'], 'end' => $priorFilters['end_date']],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function branchComparisonReport(array $filters): array
    {
        $snap = $this->salesSnapshot($filters);
        $cogs = $this->cogsByEstablishment($snap);
        $visits = $this->visitComplianceByBranch($filters);
        $networkAvg = count($snap['branches']) > 0
            ? $snap['totals']['net_sales'] / count($snap['branches'])
            : 0.0;

        $rows = [];
        foreach ($snap['branches'] as $row) {
            $estId = $row['establishment_id'];
            $cogsAmt = (float) ($cogs[$estId] ?? 0);
            $gp = round($row['net_sales'] - $cogsAmt, 2);
            $avg = $row['invoice_count'] > 0 ? $row['net_sales'] / $row['invoice_count'] : 0.0;
            $rows[] = [
                'franchisee' => $row['franchisee'],
                'branch' => $row['branch'],
                'net_sales' => $row['net_sales'],
                'invoice_count' => $row['invoice_count'],
                'avg_ticket' => round($avg, 2),
                'returns' => $row['returns'],
                'cogs' => round($cogsAmt, 2),
                'gross_profit' => $gp,
                'gross_margin' => $row['net_sales'] > 0.0001 ? round(($gp / $row['net_sales']) * 100, 2) : null,
                'vs_network' => $networkAvg > 0.0001 ? round((($row['net_sales'] / $networkAvg) - 1) * 100, 2) : null,
                'visit_compliance' => $visits[$estId] ?? null,
            ];
        }

        usort($rows, fn ($a, $b) => $b['net_sales'] <=> $a['net_sales']);

        return [
            'kpis' => [
                ['key' => 'branches', 'label' => 'report_kpi_branches', 'value' => count($rows), 'format' => 'number'],
                ['key' => 'net_sales', 'label' => 'report_kpi_net_sales', 'value' => $snap['totals']['net_sales'], 'format' => 'money'],
                ['key' => 'avg_branch', 'label' => 'report_kpi_avg_branch_sales', 'value' => round($networkAvg, 2), 'format' => 'money'],
                ['key' => 'invoices', 'label' => 'report_kpi_invoices', 'value' => $snap['totals']['invoice_count'], 'format' => 'number'],
            ],
            'columns' => [
                ['key' => 'franchisee', 'label' => 'report_col_franchisee', 'format' => 'text'],
                ['key' => 'branch', 'label' => 'report_col_branch', 'format' => 'text'],
                ['key' => 'net_sales', 'label' => 'report_col_net_sales', 'format' => 'money'],
                ['key' => 'invoice_count', 'label' => 'report_col_invoices', 'format' => 'number'],
                ['key' => 'avg_ticket', 'label' => 'report_col_avg_ticket', 'format' => 'money'],
                ['key' => 'returns', 'label' => 'report_col_returns', 'format' => 'money'],
                ['key' => 'cogs', 'label' => 'report_col_cogs', 'format' => 'money'],
                ['key' => 'gross_profit', 'label' => 'report_col_gross_profit', 'format' => 'money'],
                ['key' => 'gross_margin', 'label' => 'report_col_gross_margin', 'format' => 'percent'],
                ['key' => 'vs_network', 'label' => 'report_col_vs_network', 'format' => 'percent'],
                ['key' => 'visit_compliance', 'label' => 'report_col_visit_compliance', 'format' => 'percent'],
            ],
            'rows' => $rows,
            'totals' => [
                'net_sales' => $snap['totals']['net_sales'],
                'invoice_count' => $snap['totals']['invoice_count'],
                'returns' => $snap['totals']['returns'],
                'cogs' => round(array_sum($cogs), 2),
                'gross_profit' => round($snap['totals']['net_sales'] - array_sum($cogs), 2),
            ],
            'notes' => ['report_note_sales_basis', 'report_note_cogs'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function contractsExpiryReport(array $filters): array
    {
        $asOf = Carbon::parse($filters['as_of'])->startOfDay();
        $horizon = (int) $filters['horizon_days'];
        $until = $asOf->copy()->addDays($horizon);

        $query = FranchiseContract::query()->orderBy('end_date')->orderBy('id');
        if (! empty($filters['franchise_company_id'])) {
            $query->where('franchise_id', (int) $filters['franchise_company_id']);
        }

        $contracts = $query->get();
        $companies = $this->companyMap();
        $rows = [];
        $counts = ['expired' => 0, 'd0_30' => 0, 'd31_60' => 0, 'd61_90' => 0, 'later' => 0];

        foreach ($contracts as $contract) {
            $end = Carbon::parse($contract->end_date)->startOfDay();
            $days = (int) $asOf->diffInDays($end, false);
            $expired = $days < 0;
            if ($expired && empty($filters['include_expired'])) {
                continue;
            }
            if (! $expired && $end->gt($until)) {
                continue;
            }

            $bucket = $expired ? 'expired' : ($days <= 30 ? 'd0_30' : ($days <= 60 ? 'd31_60' : ($days <= 90 ? 'd61_90' : 'later')));
            $counts[$bucket]++;

            $rows[] = [
                'franchisee' => $this->displayCompany($companies->get((int) $contract->franchise_id)),
                'start_date' => Carbon::parse($contract->start_date)->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                'duration' => (int) $contract->contract_duration,
                'units' => (int) $contract->unite_no,
                'franchise_fee' => round((float) $contract->reality_fees, 2),
                'days_remaining' => $days,
                'bucket' => __('franchise::lang.report_expiry_'.$bucket),
                'status' => $expired
                    ? __('franchise::lang.expired_contracts')
                    : __('franchise::lang.active_contracts'),
            ];
        }

        return [
            'kpis' => [
                ['key' => 'expired', 'label' => 'report_expiry_expired', 'value' => $counts['expired'], 'format' => 'number'],
                ['key' => 'd0_30', 'label' => 'report_expiry_d0_30', 'value' => $counts['d0_30'], 'format' => 'number'],
                ['key' => 'd31_60', 'label' => 'report_expiry_d31_60', 'value' => $counts['d31_60'], 'format' => 'number'],
                ['key' => 'd61_90', 'label' => 'report_expiry_d61_90', 'value' => $counts['d61_90'], 'format' => 'number'],
                ['key' => 'later', 'label' => 'report_expiry_later', 'value' => $counts['later'], 'format' => 'number'],
            ],
            'columns' => [
                ['key' => 'franchisee', 'label' => 'report_col_franchisee', 'format' => 'text'],
                ['key' => 'start_date', 'label' => 'report_col_start_date', 'format' => 'text'],
                ['key' => 'end_date', 'label' => 'report_col_end_date', 'format' => 'text'],
                ['key' => 'duration', 'label' => 'report_col_duration', 'format' => 'number'],
                ['key' => 'units', 'label' => 'report_col_units', 'format' => 'number'],
                ['key' => 'franchise_fee', 'label' => 'report_col_contract_fee', 'format' => 'money'],
                ['key' => 'days_remaining', 'label' => 'report_col_days_remaining', 'format' => 'number'],
                ['key' => 'bucket', 'label' => 'report_col_expiry_bucket', 'format' => 'text'],
                ['key' => 'status', 'label' => 'status', 'format' => 'text'],
            ],
            'rows' => $rows,
            'totals' => [
                'units' => array_sum(array_column($rows, 'units')),
                'franchise_fee' => round(array_sum(array_column($rows, 'franchise_fee')), 2),
            ],
            'notes' => ['report_note_contracts_expiry'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function salesGrowthReport(array $filters): array
    {
        $current = $this->salesSnapshot($filters);
        $priorFilters = $this->priorPeriodFilters($filters);
        $prior = $this->salesSnapshot($priorFilters);
        $priorMap = [];
        foreach ($prior['branches'] as $row) {
            $priorMap[$row['establishment_id']] = $row;
        }

        $rows = [];
        foreach ($current['branches'] as $row) {
            $prev = $priorMap[$row['establishment_id']] ?? ['net_sales' => 0.0, 'invoice_count' => 0];
            $delta = round($row['net_sales'] - (float) $prev['net_sales'], 2);
            $rows[] = [
                'franchisee' => $row['franchisee'],
                'branch' => $row['branch'],
                'current_sales' => $row['net_sales'],
                'prior_sales' => round((float) $prev['net_sales'], 2),
                'delta' => $delta,
                'growth' => $this->growthPercent($row['net_sales'], (float) $prev['net_sales']),
                'current_invoices' => $row['invoice_count'],
                'prior_invoices' => (int) $prev['invoice_count'],
            ];
        }

        usort($rows, fn ($a, $b) => ($b['growth'] ?? -9999) <=> ($a['growth'] ?? -9999));

        $growth = $this->growthPercent($current['totals']['net_sales'], $prior['totals']['net_sales']);

        return [
            'kpis' => [
                ['key' => 'current', 'label' => 'report_kpi_current_sales', 'value' => $current['totals']['net_sales'], 'format' => 'money'],
                ['key' => 'prior', 'label' => 'report_kpi_prior_sales', 'value' => $prior['totals']['net_sales'], 'format' => 'money'],
                ['key' => 'delta', 'label' => 'report_kpi_sales_delta', 'value' => round($current['totals']['net_sales'] - $prior['totals']['net_sales'], 2), 'format' => 'money'],
                ['key' => 'growth', 'label' => 'report_kpi_growth', 'value' => $growth, 'format' => 'percent'],
            ],
            'columns' => [
                ['key' => 'franchisee', 'label' => 'report_col_franchisee', 'format' => 'text'],
                ['key' => 'branch', 'label' => 'report_col_branch', 'format' => 'text'],
                ['key' => 'current_sales', 'label' => 'report_col_current_sales', 'format' => 'money'],
                ['key' => 'prior_sales', 'label' => 'report_col_prior_sales', 'format' => 'money'],
                ['key' => 'delta', 'label' => 'report_col_delta', 'format' => 'money'],
                ['key' => 'growth', 'label' => 'report_col_growth', 'format' => 'percent'],
                ['key' => 'current_invoices', 'label' => 'report_col_current_invoices', 'format' => 'number'],
                ['key' => 'prior_invoices', 'label' => 'report_col_prior_invoices', 'format' => 'number'],
            ],
            'rows' => $rows,
            'totals' => [
                'current_sales' => $current['totals']['net_sales'],
                'prior_sales' => $prior['totals']['net_sales'],
                'delta' => round($current['totals']['net_sales'] - $prior['totals']['net_sales'], 2),
            ],
            'notes' => ['report_note_sales_basis', 'report_note_prior_period'],
            'prior_period' => ['start' => $priorFilters['start_date'], 'end' => $priorFilters['end_date']],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function profitabilityReport(array $filters): array
    {
        $snap = $this->salesSnapshot($filters);
        $cogs = $this->cogsByEstablishment($snap);
        $fees = $this->feeTotalsByEstablishment($filters, $snap);

        $rows = [];
        $totals = [
            'net_sales' => 0.0,
            'cogs' => 0.0,
            'gross_profit' => 0.0,
            'royalty' => 0.0,
            'marketing' => 0.0,
            'contribution' => 0.0,
        ];

        foreach ($snap['branches'] as $row) {
            $estId = $row['establishment_id'];
            $cogsAmt = round((float) ($cogs[$estId] ?? 0), 2);
            $royalty = round((float) ($fees[$estId]['royalty'] ?? 0), 2);
            $marketing = round((float) ($fees[$estId]['marketing'] ?? 0), 2);
            $gp = round($row['net_sales'] - $cogsAmt, 2);
            $contribution = round($gp - $royalty - $marketing, 2);

            $rows[] = [
                'franchisee' => $row['franchisee'],
                'branch' => $row['branch'],
                'net_sales' => $row['net_sales'],
                'cogs' => $cogsAmt,
                'gross_profit' => $gp,
                'gross_margin' => $row['net_sales'] > 0.0001 ? round(($gp / $row['net_sales']) * 100, 2) : null,
                'royalty' => $royalty,
                'marketing' => $marketing,
                'contribution' => $contribution,
                'contribution_margin' => $row['net_sales'] > 0.0001 ? round(($contribution / $row['net_sales']) * 100, 2) : null,
            ];

            $totals['net_sales'] += $row['net_sales'];
            $totals['cogs'] += $cogsAmt;
            $totals['gross_profit'] += $gp;
            $totals['royalty'] += $royalty;
            $totals['marketing'] += $marketing;
            $totals['contribution'] += $contribution;
        }

        foreach ($totals as $k => $v) {
            $totals[$k] = round($v, 2);
        }

        usort($rows, fn ($a, $b) => $b['contribution'] <=> $a['contribution']);

        $gm = $totals['net_sales'] > 0.0001 ? round(($totals['gross_profit'] / $totals['net_sales']) * 100, 2) : 0.0;
        $cm = $totals['net_sales'] > 0.0001 ? round(($totals['contribution'] / $totals['net_sales']) * 100, 2) : 0.0;

        return [
            'kpis' => [
                ['key' => 'net_sales', 'label' => 'report_kpi_net_sales', 'value' => $totals['net_sales'], 'format' => 'money'],
                ['key' => 'cogs', 'label' => 'report_kpi_cogs', 'value' => $totals['cogs'], 'format' => 'money'],
                ['key' => 'gross_profit', 'label' => 'report_kpi_gross_profit', 'value' => $totals['gross_profit'], 'format' => 'money'],
                ['key' => 'gross_margin', 'label' => 'report_col_gross_margin', 'value' => $gm, 'format' => 'percent'],
                ['key' => 'contribution', 'label' => 'report_kpi_contribution', 'value' => $totals['contribution'], 'format' => 'money'],
                ['key' => 'contribution_margin', 'label' => 'report_kpi_contribution_margin', 'value' => $cm, 'format' => 'percent'],
            ],
            'columns' => [
                ['key' => 'franchisee', 'label' => 'report_col_franchisee', 'format' => 'text'],
                ['key' => 'branch', 'label' => 'report_col_branch', 'format' => 'text'],
                ['key' => 'net_sales', 'label' => 'report_col_net_sales', 'format' => 'money'],
                ['key' => 'cogs', 'label' => 'report_col_cogs', 'format' => 'money'],
                ['key' => 'gross_profit', 'label' => 'report_col_gross_profit', 'format' => 'money'],
                ['key' => 'gross_margin', 'label' => 'report_col_gross_margin', 'format' => 'percent'],
                ['key' => 'royalty', 'label' => 'fee_type_royalty', 'format' => 'money'],
                ['key' => 'marketing', 'label' => 'fee_type_marketing', 'format' => 'money'],
                ['key' => 'contribution', 'label' => 'report_col_contribution', 'format' => 'money'],
                ['key' => 'contribution_margin', 'label' => 'report_col_contribution_margin', 'format' => 'percent'],
            ],
            'rows' => $rows,
            'totals' => $totals,
            'notes' => ['report_note_sales_basis', 'report_note_cogs', 'report_note_profitability'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   branches: list<array<string, mixed>>,
     *   companies: list<array<string, mixed>>,
     *   totals: array<string, float|int>,
     *   included_txns: list<array{id:int, establishment_id:int, type:string}>
     * }
     */
    private function salesSnapshot(array $filters): array
    {
        $memoKey = implode('|', [
            $filters['start_date'],
            $filters['end_date'],
            (string) ($filters['franchise_company_id'] ?? ''),
            (string) ($filters['establishment_id'] ?? ''),
        ]);
        if (isset($this->salesMemo[$memoKey])) {
            return $this->salesMemo[$memoKey];
        }

        $start = Carbon::parse($filters['start_date'])->startOfDay();
        $end = Carbon::parse($filters['end_date'])->endOfDay();
        $companies = $this->scopedCompanies($filters);
        $branches = $this->scopedBranches($filters);
        $branchesByCompany = $branches->groupBy(fn ($b) => (int) $b->franchise_id);

        $branchRows = [];
        $companyRows = [];
        $includedTxns = [];
        $totals = [
            'gross_sales' => 0.0,
            'returns' => 0.0,
            'net_sales' => 0.0,
            'invoice_count' => 0,
            'return_count' => 0,
        ];

        foreach ($companies as $company) {
            $companyBranches = $branchesByCompany->get((int) $company->id, collect());
            $estIds = $companyBranches->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($estIds === []) {
                continue;
            }

            $settings = FranchiseFeeSettings::for((int) $company->id);
            $collected = $this->salesBasis->collect($estIds, $start, $end, $settings);

            $byEst = [];
            foreach ($estIds as $estId) {
                $byEst[$estId] = [
                    'gross_sales' => 0.0,
                    'returns' => 0.0,
                    'net_sales' => 0.0,
                    'invoice_count' => 0,
                    'return_count' => 0,
                ];
            }

            foreach ($collected['included'] as $line) {
                $estId = (int) $line['establishment_id'];
                if (! isset($byEst[$estId])) {
                    continue;
                }
                $contrib = (float) $line['amount_contribution'];
                $type = (string) $line['transaction_type'];
                $byEst[$estId]['net_sales'] += $contrib;
                if ($type === 'sell-return') {
                    $byEst[$estId]['returns'] += abs($contrib);
                    $byEst[$estId]['return_count']++;
                } else {
                    $byEst[$estId]['gross_sales'] += $contrib;
                    $byEst[$estId]['invoice_count']++;
                }
                $includedTxns[] = [
                    'id' => (int) $line['transaction_id'],
                    'establishment_id' => $estId,
                    'type' => $type,
                ];
            }

            $companyNet = 0.0;
            $companyGross = 0.0;
            $companyReturns = 0.0;
            $companyInvoices = 0;
            $companyReturnCount = 0;

            foreach ($companyBranches as $branch) {
                $estId = (int) $branch->id;
                $agg = $byEst[$estId];
                $net = round($agg['net_sales'], 2);
                $gross = round($agg['gross_sales'], 2);
                $returns = round($agg['returns'], 2);
                $branchRows[] = [
                    'company_id' => (int) $company->id,
                    'establishment_id' => $estId,
                    'franchisee' => $this->displayCompany($company),
                    'branch' => $this->displayBranch($branch),
                    'gross_sales' => $gross,
                    'returns' => $returns,
                    'net_sales' => $net,
                    'invoice_count' => (int) $agg['invoice_count'],
                    'return_count' => (int) $agg['return_count'],
                ];
                $companyNet += $net;
                $companyGross += $gross;
                $companyReturns += $returns;
                $companyInvoices += (int) $agg['invoice_count'];
                $companyReturnCount += (int) $agg['return_count'];
            }

            $companyRows[] = [
                'company_id' => (int) $company->id,
                'franchisee' => $this->displayCompany($company),
                'gross_sales' => round($companyGross, 2),
                'returns' => round($companyReturns, 2),
                'net_sales' => round($companyNet, 2),
                'invoice_count' => $companyInvoices,
                'return_count' => $companyReturnCount,
            ];

            $totals['gross_sales'] += $companyGross;
            $totals['returns'] += $companyReturns;
            $totals['net_sales'] += $companyNet;
            $totals['invoice_count'] += $companyInvoices;
            $totals['return_count'] += $companyReturnCount;
        }

        $totals['gross_sales'] = round($totals['gross_sales'], 2);
        $totals['returns'] = round($totals['returns'], 2);
        $totals['net_sales'] = round($totals['net_sales'], 2);

        return $this->salesMemo[$memoKey] = [
            'branches' => $branchRows,
            'companies' => $companyRows,
            'totals' => $totals,
            'included_txns' => $includedTxns,
        ];
    }

    /**
     * @param  array<string, mixed>  $snap
     * @return array<int, float>
     */
    private function cogsByEstablishment(array $snap): array
    {
        $out = [];
        foreach ($snap['branches'] as $row) {
            $out[(int) $row['establishment_id']] = 0.0;
        }

        $txns = $snap['included_txns'] ?? [];
        if ($txns === []) {
            return $out;
        }

        $sellIds = [];
        $returnIds = [];
        $estByTxn = [];
        foreach ($txns as $txn) {
            $estByTxn[$txn['id']] = $txn['establishment_id'];
            if ($txn['type'] === 'sell-return') {
                $returnIds[] = $txn['id'];
            } else {
                $sellIds[] = $txn['id'];
            }
        }

        if ($this->costing->isActive() && Schema::hasTable('inventory_cost_movements')) {
            if ($sellIds !== []) {
                $sales = DB::table('inventory_cost_movements')
                    ->selectRaw('transaction_id, SUM(total_cost) as total_cost')
                    ->whereIn('transaction_id', $sellIds)
                    ->where('movement_type', 'sale')
                    ->groupBy('transaction_id')
                    ->pluck('total_cost', 'transaction_id');
                foreach ($sales as $txnId => $cost) {
                    $estId = $estByTxn[(int) $txnId] ?? 0;
                    if ($estId > 0) {
                        $out[$estId] = ($out[$estId] ?? 0) + (float) $cost;
                    }
                }
            }
            if ($returnIds !== []) {
                $returns = DB::table('inventory_cost_movements')
                    ->selectRaw('transaction_id, SUM(total_cost) as total_cost')
                    ->whereIn('transaction_id', $returnIds)
                    ->where('movement_type', 'sell_return')
                    ->groupBy('transaction_id')
                    ->pluck('total_cost', 'transaction_id');
                foreach ($returns as $txnId => $cost) {
                    $estId = $estByTxn[(int) $txnId] ?? 0;
                    if ($estId > 0) {
                        $out[$estId] = ($out[$estId] ?? 0) - (float) $cost;
                    }
                }
            }
        } else {
            if ($sellIds !== [] && Schema::hasTable('transaction_sell_lines')) {
                $sales = DB::table('transaction_sell_lines as tsl')
                    ->join('product_products as p', 'p.id', '=', 'tsl.product_id')
                    ->whereIn('tsl.transaction_id', $sellIds)
                    ->selectRaw('tsl.transaction_id, SUM(COALESCE(tsl.qyt,0) * COALESCE(p.cost,0)) as total_cost')
                    ->groupBy('tsl.transaction_id')
                    ->pluck('total_cost', 'transaction_id');
                foreach ($sales as $txnId => $cost) {
                    $estId = $estByTxn[(int) $txnId] ?? 0;
                    if ($estId > 0) {
                        $out[$estId] = ($out[$estId] ?? 0) + (float) $cost;
                    }
                }
            }
            if ($returnIds !== [] && Schema::hasTable('transactione_purchases_lines')) {
                $returns = DB::table('transactione_purchases_lines as tpl')
                    ->join('product_products as p', 'p.id', '=', 'tpl.product_id')
                    ->whereIn('tpl.transaction_id', $returnIds)
                    ->selectRaw('tpl.transaction_id, SUM(COALESCE(tpl.qyt,0) * COALESCE(p.cost,0)) as total_cost')
                    ->groupBy('tpl.transaction_id')
                    ->pluck('total_cost', 'transaction_id');
                foreach ($returns as $txnId => $cost) {
                    $estId = $estByTxn[(int) $txnId] ?? 0;
                    if ($estId > 0) {
                        $out[$estId] = ($out[$estId] ?? 0) - (float) $cost;
                    }
                }
            }
        }

        foreach ($out as $estId => $amount) {
            $out[$estId] = round(max(0, $amount), 2);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, array{royalty: float, marketing: float}>
     */
    private function feeTotalsByCompany(array $filters): array
    {
        $rows = $this->accrualQuery($filters)->get();
        $out = [];
        foreach ($rows as $accrual) {
            $cid = (int) $accrual->franchise_company_id;
            $out[$cid] ??= ['royalty' => 0.0, 'marketing' => 0.0];
            $type = (string) $accrual->fee_type;
            if (isset($out[$cid][$type])) {
                $out[$cid][$type] += (float) $accrual->net_amount;
            }
        }

        return $out;
    }

    /**
     * Allocate aggregate accruals to branches by sales share.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $snap
     * @return array<int, array{royalty: float, marketing: float}>
     */
    private function feeTotalsByEstablishment(array $filters, array $snap): array
    {
        $out = [];
        foreach ($snap['branches'] as $row) {
            $out[(int) $row['establishment_id']] = ['royalty' => 0.0, 'marketing' => 0.0];
        }

        $salesByCompany = [];
        foreach ($snap['branches'] as $row) {
            $salesByCompany[$row['company_id']][(int) $row['establishment_id']] = (float) $row['net_sales'];
        }

        foreach ($this->accrualQuery($filters)->get() as $accrual) {
            $type = (string) $accrual->fee_type;
            if (! in_array($type, [FranchiseFeeTypes::ROYALTY, FranchiseFeeTypes::MARKETING], true)) {
                continue;
            }
            $amount = (float) $accrual->net_amount;
            $estId = (int) $accrual->establishment_id;
            if ($estId > 0) {
                $out[$estId] ??= ['royalty' => 0.0, 'marketing' => 0.0];
                $out[$estId][$type] += $amount;
                continue;
            }

            $cid = (int) $accrual->franchise_company_id;
            $shares = $salesByCompany[$cid] ?? [];
            $base = array_sum($shares);
            if ($base <= 0.0001 || $shares === []) {
                continue;
            }
            foreach ($shares as $branchId => $sales) {
                $out[$branchId] ??= ['royalty' => 0.0, 'marketing' => 0.0];
                $out[$branchId][$type] += $amount * ($sales / $base);
            }
        }

        return $out;
    }

    /**
     * @return array<int, float>
     */
    private function outstandingByCompany(): array
    {
        return FranchiseFeeAccrual::query()
            ->whereNotIn('status', [FranchiseFeeStatuses::PAID, FranchiseFeeStatuses::CANCELLED])
            ->selectRaw('franchise_company_id, SUM(net_amount) as total')
            ->groupBy('franchise_company_id')
            ->pluck('total', 'franchise_company_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, float|null>
     */
    private function visitComplianceByCompany(array $filters): array
    {
        $byBranch = $this->visitComplianceByBranch($filters);
        $branches = $this->scopedBranches($filters);
        $acc = [];
        foreach ($branches as $branch) {
            $cid = (int) $branch->franchise_id;
            $score = $byBranch[(int) $branch->id] ?? null;
            if ($score === null) {
                continue;
            }
            $acc[$cid]['sum'] = ($acc[$cid]['sum'] ?? 0) + $score;
            $acc[$cid]['n'] = ($acc[$cid]['n'] ?? 0) + 1;
        }

        $out = [];
        foreach ($acc as $cid => $row) {
            $out[$cid] = $row['n'] > 0 ? round($row['sum'] / $row['n'], 2) : null;
        }

        return $out;
    }

    /**
     * Latest approved visit compliance per branch: pass / (pass + follow_up).
     *
     * @param  array<string, mixed>  $filters
     * @return array<int, float|null>
     */
    private function visitComplianceByBranch(array $filters): array
    {
        if (! Schema::hasTable('franchise_visits')) {
            return [];
        }

        $query = FranchiseVisit::query()
            ->where('status', FranchiseVisitStatuses::APPROVED)
            ->whereBetween('visited_at', [
                Carbon::parse($filters['start_date'])->startOfDay(),
                Carbon::parse($filters['end_date'])->endOfDay(),
            ])
            ->orderByDesc('visited_at')
            ->orderByDesc('id');

        if (! empty($filters['franchise_company_id'])) {
            $query->where('franchise_company_id', (int) $filters['franchise_company_id']);
        }
        if (! empty($filters['establishment_id'])) {
            $query->where('establishment_id', (int) $filters['establishment_id']);
        }

        $seen = [];
        $out = [];
        foreach ($query->get(['id', 'establishment_id', 'summary']) as $visit) {
            $estId = (int) $visit->establishment_id;
            if (isset($seen[$estId])) {
                continue;
            }
            $seen[$estId] = true;
            $summary = is_array($visit->summary) ? $visit->summary : [];
            $pass = (int) ($summary[FranchiseVisitResults::PASS] ?? 0);
            $follow = (int) ($summary[FranchiseVisitResults::FOLLOW_UP] ?? 0);
            $den = $pass + $follow;
            $out[$estId] = $den > 0 ? round(($pass / $den) * 100, 2) : null;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, int>
     */
    private function branchCountByCompany(array $filters): array
    {
        $counts = [];
        foreach ($this->scopedBranches($filters) as $branch) {
            $cid = (int) $branch->franchise_id;
            $counts[$cid] = ($counts[$cid] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function accrualQuery(array $filters, ?string $feeType = null)
    {
        $query = FranchiseFeeAccrual::query()
            ->where('status', '!=', FranchiseFeeStatuses::CANCELLED)
            ->whereDate('period_start', '<=', $filters['end_date'])
            ->whereDate('period_end', '>=', $filters['start_date'])
            ->orderBy('period_start')
            ->orderBy('id');

        if ($feeType) {
            $query->where('fee_type', $feeType);
        }
        if (! empty($filters['franchise_company_id'])) {
            $query->where('franchise_company_id', (int) $filters['franchise_company_id']);
        }
        if (! empty($filters['establishment_id'])) {
            $estId = (int) $filters['establishment_id'];
            $query->where(function ($q) use ($estId) {
                $q->where('establishment_id', $estId)->orWhere('establishment_id', 0);
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, FranchiseCompanies>
     */
    private function scopedCompanies(array $filters): Collection
    {
        $query = FranchiseCompanies::query()->orderBy('name_ar');
        if (! empty($filters['franchise_company_id'])) {
            $query->where('id', (int) $filters['franchise_company_id']);
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Establishment>
     */
    private function scopedBranches(array $filters): Collection
    {
        $query = Establishment::withoutGlobalScope('excludeFranchise')
            ->where('is_franchise', 1)
            ->whereNotNull('franchise_id')
            ->where('franchise_id', '>', 0)
            ->orderBy('name');

        if (! empty($filters['franchise_company_id'])) {
            $query->where('franchise_id', (int) $filters['franchise_company_id']);
        }
        if (! empty($filters['establishment_id'])) {
            $query->where('id', (int) $filters['establishment_id']);
        }

        return $query->get();
    }

    /**
     * @return Collection<int, FranchiseCompanies>
     */
    private function companyMap(): Collection
    {
        return FranchiseCompanies::query()->get()->keyBy('id');
    }

    /**
     * @return Collection<int, Establishment>
     */
    private function branchMap(): Collection
    {
        return Establishment::withoutGlobalScope('excludeFranchise')
            ->where('is_franchise', 1)
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function priorPeriodFilters(array $filters): array
    {
        $start = Carbon::parse($filters['start_date'])->startOfDay();
        $end = Carbon::parse($filters['end_date'])->startOfDay();
        $days = $start->diffInDays($end) + 1;
        $priorEnd = $start->copy()->subDay();
        $priorStart = $priorEnd->copy()->subDays($days - 1);

        $prior = $filters;
        $prior['start_date'] = $priorStart->toDateString();
        $prior['end_date'] = $priorEnd->toDateString();

        return $prior;
    }

    private function growthPercent(float $current, float $prior): ?float
    {
        if (abs($prior) < 0.0001) {
            return abs($current) < 0.0001 ? 0.0 : null;
        }

        return round((($current - $prior) / abs($prior)) * 100, 2);
    }

    private function ageBucket(int $days): string
    {
        if ($days <= 30) {
            return 'current';
        }
        if ($days <= 60) {
            return 'd31_60';
        }
        if ($days <= 90) {
            return 'd61_90';
        }

        return 'd90_plus';
    }

    private function parseDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
