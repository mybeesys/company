<?php

namespace Modules\Franchise\Http\Controllers;

use App\Helpers\CurrencyHelper;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Franchise\Services\FranchiseGrantorReportService;
use Modules\Franchise\Support\FranchiseAccess;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchisePermissions;
use Modules\Franchise\Support\FranchiseReportCatalog;
use Modules\General\Models\Actions;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FranchiseReportController extends Controller
{
    public function __construct(
        private readonly FranchiseGrantorReportService $reports,
    ) {}

    public function index()
    {
        $this->authorizeGrantor();

        $userId = (int) Auth::id();
        $cards = [];
        foreach (FranchiseReportCatalog::all() as $report) {
            $lastAction = DB::table('actions')
                ->where('user_id', $userId)
                ->where('type', 'franchise_report')
                ->where('action', 'view')
                ->where('name', $report['name'])
                ->orderByDesc('created_at')
                ->first();

            $report['last_used_at'] = $lastAction->created_at ?? null;
            $report['url'] = route('franchise.reports.show', $report['key']);
            $cards[] = $report;
        }

        usort($cards, function ($a, $b) {
            if ($a['last_used_at'] == $b['last_used_at']) {
                return 0;
            }
            if ($a['last_used_at'] == null) {
                return 1;
            }
            if ($b['last_used_at'] == null) {
                return -1;
            }

            return $a['last_used_at'] > $b['last_used_at'] ? -1 : 1;
        });

        return view('franchise::reports.index', [
            'reports' => $cards,
        ]);
    }

    public function show(Request $request, string $report)
    {
        $this->authorizeGrantor();

        $meta = FranchiseReportCatalog::find($report);
        if (! $meta) {
            abort(404);
        }

        $filters = $this->reports->filtersFromRequest($request);
        $payload = $this->reports->build($report, $filters);

        if ($request->query('export') === 'csv') {
            FranchiseAccess::authorize(FranchisePermissions::for('Reports', 'print'));

            return $this->csv($meta, $payload);
        }

        $companyId = $filters['franchise_company_id'] ?? null;

        return view('franchise::reports.show', [
            'meta' => $meta,
            'reportKey' => $report,
            'filters' => $filters,
            'payload' => $payload,
            'companies' => $this->reports->companiesForSelect(),
            'branches' => $this->reports->branchesForSelect($companyId),
            'canPrint' => FranchiseAccess::can(FranchisePermissions::for('Reports', 'print')),
            'companyName' => function_exists('company_header_name') ? company_header_name() : null,
        ]);
    }

    public function track(Request $request)
    {
        $this->authorizeGrantor();

        $validated = $request->validate([
            'name' => 'required|string|max:120',
        ]);

        Actions::create([
            'user_id' => Auth::id(),
            'type' => 'franchise_report',
            'action' => 'view',
            'name' => $validated['name'],
        ]);

        return response()->json(['success' => true]);
    }

    private function authorizeGrantor(): void
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Reports', 'show'));
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.report_grantor_only');
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $payload
     */
    private function csv(array $meta, array $payload): StreamedResponse
    {
        $filename = $meta['key'].'-'.now()->format('Ymd-His').'.csv';
        $columns = $payload['columns'] ?? [];
        $rows = $payload['rows'] ?? [];

        return response()->streamDownload(function () use ($columns, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($col) => __('franchise::lang.'.$col['label']), $columns));
            foreach ($rows as $row) {
                $line = [];
                foreach ($columns as $col) {
                    $value = $row[$col['key']] ?? '';
                    $line[] = $this->csvValue($value, $col['format'] ?? 'text');
                }
                fputcsv($out, $line);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function csvValue(mixed $value, string $format): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if ($format === 'money') {
            return CurrencyHelper::format_accounting_amount($value, false);
        }
        if ($format === 'percent') {
            return number_format((float) $value, 2).'%';
        }

        return (string) $value;
    }
}
