@extends('layouts.app')
@php
    $vr = $visitRoutes ?? [
        'index' => 'franchise.visits.index',
        'create' => 'franchise.visits.create',
        'edit' => 'franchise.visits.edit',
        'show' => 'franchise.visits.show',
    ];
    $pageTitle = $pageTitle ?? __('franchise::lang.visits_title');
    $listTitle = $listTitle ?? __('franchise::lang.visits_list_title');
@endphp
@section('title', $pageTitle)

@php
    $isRtl = app()->getLocale() === 'ar';
    $statusBadge = [
        'draft' => 'badge-light-warning',
        'submitted' => 'badge-light-primary',
        'approved' => 'badge-light-success',
        'cancelled' => 'badge-light-danger',
    ];
@endphp

@section('css')
@include('franchise::partials.select2-css')
<style>
    .fv-page { --fv-line:#ece7d8; --fv-soft:#fbf8ef; --fv-brand: var(--bs-primary, #e9b71f); }
    .fv-page .fv-hero {
        border:1px solid var(--fv-line); border-radius:1.25rem; padding:1.45rem 1.65rem;
        background: radial-gradient(900px 220px at 100% -30%, color-mix(in srgb, var(--fv-brand) 20%, transparent), transparent 58%),
            linear-gradient(160deg, #fff 0%, var(--fv-soft) 100%);
        margin-bottom:1.35rem; box-shadow:0 12px 28px rgba(30,33,41,.045);
    }
    .fv-page .fv-panel { border:1px solid var(--fv-line); border-radius:1.2rem; background:#fff; overflow:hidden; box-shadow:0 10px 26px rgba(30,33,41,.04); }
    .fv-page .table thead th { background:var(--fv-soft); }
</style>
@endsection

@section('content')
<div class="container-fluid py-3 fv-page franchise-select2-scope" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    @include('franchise::partials.workspace-nav', [
        'area' => 'branches',
        'branchSub' => (($visitKind ?? '') === 'ops') ? 'ops' : 'visits',
    ])
    @if (session('success')) <div class="alert alert-success mb-5">{{ session('success') }}</div> @endif
    @if (session('error')) <div class="alert alert-danger mb-5">{{ session('error') }}</div> @endif

    <div class="fv-hero">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <h1 class="fs-2x fw-bolder text-gray-900 mb-0">{{ $pageTitle }}</h1>
            </div>
            @if ($canCreate ?? false)
                <a href="{{ route($vr['create'], array_filter(['franchise_id' => $filterFranchiseId ?? null])) }}" class="btn btn-primary">
                    <i class="ki-outline ki-plus fs-2"></i> {{ $startTitle ?? __('franchise::lang.visit_start') }}
                </a>
            @endif
        </div>
        @if (! empty($filterFranchiseId) && ! ($isFranchisee ?? false))
            <div class="d-flex flex-wrap align-items-center gap-2 mt-4">
                <span class="badge badge-light-primary fs-7 fw-semibold">{{ $filterFranchiseName }}</span>
                <a href="{{ route($vr['index']) }}" class="fs-8 fw-semibold">{{ __('franchise::lang.branches_clear_filter') }}</a>
            </div>
        @endif
    </div>

    @if (!empty($canAssign) || (($visitKind ?? '') === 'ops' && isset($assignments)))
        <div class="fv-panel card card-flush mb-5">
            <div class="card-header border-0 pt-6">
                <div class="card-title">
                    <h3 class="fw-bold">{{ __('franchise::lang.ops_visit_assign_title') }}</h3>
                </div>
            </div>
            <div class="card-body pt-0">
                <p class="text-muted fs-7 mb-5">{{ __('franchise::lang.ops_visit_assign_lead') }}</p>
                @if (!empty($canAssign))
                    <form method="post" action="{{ route('franchise.ops-visits.assign') }}" class="row g-3 align-items-end mb-8" id="opsAssignForm">
                        @csrf
                        <div class="col-md-4">
                            <label class="form-label fw-bold required">{{ __('franchise::lang.visit_select_franchisee') }}</label>
                            <select name="franchise_company_id" id="opsAssignCompany" class="form-select form-select-sm js-franchise-select2" required>
                                <option value="">—</option>
                                @foreach (($assignCompanies ?? []) as $company)
                                    <option value="{{ $company->id }}" @selected((int) ($filterFranchiseId ?? 0) === (int) $company->id)>{{ $company->name_ar }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-bold required">{{ __('franchise::lang.ops_visit_assign_employee') }}</label>
                            <select name="employee_id" id="opsAssignEmployee" class="form-select form-select-sm js-franchise-select2" required>
                                <option value="">{{ __('franchise::lang.ops_visit_assign_pick') }}</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-primary w-100">{{ __('franchise::lang.ops_visit_assign_save') }}</button>
                        </div>
                    </form>
                @endif
                <div class="table-responsive">
                    <table class="table align-middle table-row-dashed fs-7 gy-3">
                        <thead>
                            <tr class="text-muted fw-bold">
                                <th>{{ __('franchise::lang.visit_company') }}</th>
                                <th>{{ __('franchise::lang.ops_visit_current_assignee') }}</th>
                                @if (!empty($canAssign))<th class="text-end">{{ __('franchise::lang.actions') }}</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse (($assignments ?? []) as $row)
                                <tr>
                                    <td>{{ $row->company->name_ar ?? '—' }}</td>
                                    <td>
                                        {{ $row->employee->name ?? '—' }}
                                        @if ($row->employee && empty($row->employee->franchise_id))
                                            <span class="badge badge-light">{{ __('franchise::lang.ops_visit_employee_hq') }}</span>
                                        @endif
                                    </td>
                                    @if (!empty($canAssign))
                                        <td class="text-end">
                                            <form method="post" action="{{ route('franchise.ops-visits.unassign', $row->id) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-light-danger">{{ __('franchise::lang.ops_visit_unassign') }}</button>
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-muted">{{ __('franchise::lang.ops_visit_no_assignee') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <div class="fv-panel card card-flush">
        <div class="card-header border-0 pt-6">
            <div class="card-title">
                <h3 class="fw-bold">{{ $listTitle }}</h3>
            </div>
            @unless ($isFranchisee ?? false)
            <div class="card-toolbar">
                <form method="get" class="d-flex gap-2">
                    @if (! empty($filterFranchiseId))
                        <input type="hidden" name="franchise_id" value="{{ $filterFranchiseId }}">
                    @endif
                    <select name="status" class="form-select form-select-sm w-200px js-franchise-select2" onchange="this.form.submit()">
                        <option value="">{{ __('franchise::lang.visit_filter_all') }}</option>
                        @foreach (['draft','submitted','approved','cancelled'] as $st)
                            <option value="{{ $st }}" @selected(($statusFilter ?? '') === $st)>{{ __('franchise::lang.visit_status_'.$st) }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            @endunless
        </div>
        <div class="card-body pt-0">
            <div class="table-responsive">
                <table class="table align-middle table-row-dashed fs-6 gy-4">
                    <thead>
                        <tr class="text-gray-500 fw-bold fs-7 text-uppercase">
                            <th>{{ __('franchise::lang.visit_ref') }}</th>
                            <th>{{ __('franchise::lang.visit_company') }}</th>
                            <th>{{ __('franchise::lang.visit_branch') }}</th>
                            <th>{{ __('franchise::lang.visit_date') }}</th>
                            <th>{{ __('franchise::lang.status') }}</th>
                            <th>{{ __('franchise::lang.visit_issues_count') }}</th>
                            <th class="text-end">{{ __('franchise::lang.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($visits as $row)
                            @php $sum = $row->summary ?? []; @endphp
                            <tr>
                                <td class="fw-bold">{{ $row->reference_no }}</td>
                                <td>{{ $row->company->name_ar ?? '—' }}</td>
                                <td>{{ $row->establishment->name ?? '—' }}</td>
                                <td>{{ optional($row->visited_at)->format('Y-m-d H:i') }}</td>
                                <td>
                                    <span class="badge {{ $statusBadge[$row->status] ?? 'badge-light' }}">
                                        {{ __('franchise::lang.visit_status_'.$row->status) }}
                                    </span>
                                    @if (($sum['critical_open'] ?? 0) > 0)
                                        <span class="badge badge-light-danger">{{ __('franchise::lang.visit_critical_open') }} {{ $sum['critical_open'] }}</span>
                                    @endif
                                </td>
                                <td>
                                    @php $follow = (int) ($sum['follow_up'] ?? 0) + (int) ($sum['unverified'] ?? 0); @endphp
                                    @if ($follow > 0)
                                        <span class="badge badge-light-danger">{{ $follow }}</span>
                                    @else
                                        <span class="text-muted">0</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if ($row->status === 'draft' && ($canCreate ?? false))
                                        <a href="{{ route($vr['edit'], $row->id) }}" class="btn btn-sm btn-light-primary">{{ __('franchise::lang.visit_continue') }}</a>
                                    @else
                                        <a href="{{ route($vr['show'], $row->id) }}" class="btn btn-sm btn-light">{{ __('franchise::lang.visit_view_report') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-10">{{ __('franchise::lang.visit_no_rows') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $visits->links() }}</div>
        </div>
    </div>
</div>
@endsection

@section('script')
@include('franchise::partials.select2-js')
<script>
(function () {
    if (window.MyBeeFranchiseSelect2) window.MyBeeFranchiseSelect2.initAll();
    const company = document.getElementById('opsAssignCompany');
    const employee = document.getElementById('opsAssignEmployee');
    if (!company || !employee) return;
    const url = @json(route('franchise.ops-visits.employees'));
    const hqLabel = @json(__('franchise::lang.ops_visit_employee_hq'));
    function loadEmployees() {
        employee.innerHTML = '<option value="">' + @json(__('franchise::lang.ops_visit_assign_pick')) + '</option>';
        if (window.MyBeeFranchiseSelect2) window.MyBeeFranchiseSelect2.refresh(employee);
        if (!company.value) return;
        fetch(url + '?franchise_company_id=' + encodeURIComponent(company.value), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(r => r.json()).then(function (json) {
            (json.data || []).forEach(function (row) {
                const opt = document.createElement('option');
                opt.value = row.id;
                opt.textContent = row.name + (row.is_hq ? ' · ' + hqLabel : '');
                employee.appendChild(opt);
            });
            if (window.MyBeeFranchiseSelect2) window.MyBeeFranchiseSelect2.refresh(employee);
        });
    }
    if (window.jQuery) window.jQuery(company).on('change', loadEmployees);
    else company.addEventListener('change', loadEmployees);
    if (company.value) loadEmployees();
})();
</script>
@endsection
