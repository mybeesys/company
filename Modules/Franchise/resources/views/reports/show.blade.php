@extends('layouts.app')
@section('title', __($meta['translation']))

@php
    use App\Helpers\CurrencyHelper;
    $isRtl = app()->getLocale() === 'ar';
    $needsPeriod = \Modules\Franchise\Support\FranchiseReportCatalog::needsPeriod($reportKey);
    $isContracts = $reportKey === \Modules\Franchise\Support\FranchiseReportCatalog::CONTRACTS_EXPIRY;
    $hintKey = 'report_'.str_replace('-', '_', $reportKey).'_hint';
    $fmt = function ($value, string $format) {
        if ($value === null || $value === '') {
            return '—';
        }
        return match ($format) {
            'money' => CurrencyHelper::format_accounting_amount($value),
            'percent' => number_format((float) $value, 2).'%',
            'number' => number_format((float) $value, is_float($value + 0) && floor((float) $value) != (float) $value ? 2 : 0),
            default => (string) $value,
        };
    };
    $query = request()->except(['export']);
@endphp

@section('css')
    @include('franchise::reports.partials.styles')
    @include('franchise::partials.select2-css')
@stop

@section('content')
<div class="container-fluid py-3 franchise-report-page franchise-select2-scope" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    <div class="fr-print-header text-center mb-4">
        <h2>{{ $companyName }}</h2>
        <h4>@lang($meta['translation'])</h4>
        @if ($needsPeriod)
            <p class="small text-muted mb-0">{{ $filters['start_date'] }} — {{ $filters['end_date'] }}</p>
        @else
            <p class="small text-muted mb-0">@lang('franchise::lang.report_as_of'): {{ $filters['as_of'] }}</p>
        @endif
    </div>

    <div class="fr-banner no-print">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="text-muted small">{{ $companyName }}</div>
                <h1 class="fs-2x fw-bolder text-gray-900 mb-1">@lang($meta['translation'])</h1>
                <p class="text-muted mb-0">@lang('franchise::lang.'.$hintKey)</p>
                @if (! empty($payload['prior_period']))
                    <p class="text-muted mb-0 small mt-1">
                        @lang('franchise::lang.report_prior_period_label', [
                            'from' => $payload['prior_period']['start'],
                            'to' => $payload['prior_period']['end'],
                        ])
                    </p>
                @endif
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('franchise.reports.index') }}" class="btn btn-sm btn-light">
                    @lang('franchise::lang.report_back')
                </a>
                @if ($canPrint)
                    <button type="button" class="btn btn-sm btn-success" onclick="window.print()">
                        <i class="fa fa-print"></i> @lang('franchise::lang.report_print')
                    </button>
                    <a href="{{ route('franchise.reports.show', array_merge(['report' => $reportKey], $query, ['export' => 'csv'])) }}"
                       class="btn btn-sm btn-light-primary">
                        @lang('franchise::lang.report_export_csv')
                    </a>
                @endif
            </div>
        </div>
    </div>

    <form method="GET" class="fr-filters no-print">
        <div class="row g-3 align-items-end">
            @if ($needsPeriod)
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small mb-1">@lang('franchise::lang.report_from_date')</label>
                    <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $filters['start_date'] }}">
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small mb-1">@lang('franchise::lang.report_to_date')</label>
                    <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $filters['end_date'] }}">
                </div>
            @else
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small mb-1">@lang('franchise::lang.report_as_of')</label>
                    <input type="date" name="as_of" class="form-control form-control-sm" value="{{ $filters['as_of'] }}">
                </div>
            @endif
            <div class="col-md-6 col-lg-3">
                <label class="form-label small mb-1">@lang('franchise::lang.report_col_franchisee')</label>
                <select name="franchise_company_id" class="form-select form-select-sm" id="fr_company">
                    <option value="">@lang('franchise::lang.fees_filter_all_companies')</option>
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}" @selected((int) ($filters['franchise_company_id'] ?? 0) === (int) $company->id)>
                            {{ app()->getLocale() === 'ar' ? $company->name_ar : ($company->name_en ?: $company->name_ar) }}
                        </option>
                    @endforeach
                </select>
            </div>
            @unless ($isContracts)
                <div class="col-md-6 col-lg-3">
                    <label class="form-label small mb-1">@lang('franchise::lang.report_col_branch')</label>
                    <select name="establishment_id" class="form-select form-select-sm" id="fr_branch">
                        <option value="">@lang('franchise::lang.all')</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((int) ($filters['establishment_id'] ?? 0) === (int) $branch->id)>
                                {{ app()->getLocale() === 'ar' ? $branch->name : ($branch->name_en ?: $branch->name) }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endunless
            @if ($isContracts)
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small mb-1">@lang('franchise::lang.report_horizon_days')</label>
                    <select name="horizon_days" class="form-select form-select-sm">
                        @foreach ([30, 60, 90, 180, 365] as $days)
                            <option value="{{ $days }}" @selected((int) $filters['horizon_days'] === $days)>{{ $days }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small mb-1">@lang('franchise::lang.report_include_expired')</label>
                    <select name="include_expired" class="form-select form-select-sm">
                        <option value="1" @selected(! empty($filters['include_expired']))>@lang('franchise::lang.report_yes')</option>
                        <option value="0" @selected(empty($filters['include_expired']))>@lang('franchise::lang.report_no')</option>
                    </select>
                </div>
            @endif
            <div class="col-md-12 col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">@lang('franchise::lang.report_filter')</button>
                <a href="{{ route('franchise.reports.show', $reportKey) }}" class="btn btn-light btn-sm">@lang('franchise::lang.report_reset')</a>
            </div>
        </div>
    </form>

    @foreach (($payload['notes'] ?? []) as $note)
        <div class="fr-note">@lang('franchise::lang.'.$note)</div>
    @endforeach

    <div class="row g-3 mb-4">
        @foreach (($payload['kpis'] ?? []) as $kpi)
            <div class="col-6 col-md-4 col-xl">
                <div class="fr-kpi">
                    <div class="lbl">@lang('franchise::lang.'.$kpi['label'])</div>
                    <div class="val">{!! ($kpi['format'] ?? '') === 'money' ? $fmt($kpi['value'], $kpi['format']) : e($fmt($kpi['value'], $kpi['format'] ?? '')) !!}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="fr-panel">
        <div class="table-responsive">
            <table class="table table-row-bordered align-middle gs-0 gy-3 mb-0">
                <thead>
                    <tr>
                        @foreach (($payload['columns'] ?? []) as $col)
                            <th class="{{ in_array($col['format'], ['money', 'percent', 'number'], true) ? 'num' : '' }}">
                                @lang('franchise::lang.'.$col['label'])
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse (($payload['rows'] ?? []) as $row)
                        <tr>
                            @foreach ($payload['columns'] as $col)
                                @php
                                    $value = $row[$col['key']] ?? null;
                                    $cls = in_array($col['format'], ['money', 'percent', 'number'], true) ? 'num' : '';
                                    if (in_array($col['key'], ['growth', 'delta', 'contribution', 'gross_profit', 'vs_network'], true) && is_numeric($value)) {
                                        $cls .= ((float) $value) < 0 ? ' is-neg' : (((float) $value) > 0 ? ' is-pos' : '');
                                    }
                                @endphp
                                <td class="{{ $cls }}">{!! $col['format'] === 'money' ? $fmt($value, $col['format']) : e($fmt($value, $col['format'])) !!}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($payload['columns'] ?? []) }}" class="text-center text-muted py-8">
                                @lang('franchise::lang.report_empty')
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if (! empty($payload['rows']) && ! empty($payload['totals']))
                    <tfoot>
                        <tr>
                            @foreach ($payload['columns'] as $i => $col)
                                @php
                                    $totalVal = $payload['totals'][$col['key']] ?? null;
                                @endphp
                                <td class="{{ in_array($col['format'], ['money', 'percent', 'number'], true) ? 'num' : '' }}">
                                    @if ($i === 0)
                                        @lang('franchise::lang.report_total')
                                    @elseif ($totalVal !== null)
                                        {!! $col['format'] === 'money' ? $fmt($totalVal, $col['format']) : e($fmt($totalVal, $col['format'])) !!}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
@endsection

@section('script')
    @include('franchise::partials.select2-js')
    <script>
        (function () {
            if (window.jQuery && $.fn.select2) {
                $('#fr_company, #fr_branch').select2({ width: '100%' });
            }
        })();
    </script>
@stop
