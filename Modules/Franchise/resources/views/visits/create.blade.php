@extends('layouts.app')
@php
    $vr = $visitRoutes ?? ['index' => 'franchise.visits.index', 'store' => 'franchise.visits.store', 'establishments' => 'franchise.visits.establishments'];
    $startTitle = $startTitle ?? __('franchise::lang.visit_start');
    $startCta = $startCta ?? __('franchise::lang.visit_start_cta');
@endphp
@section('title', $startTitle)

@php $isRtl = app()->getLocale() === 'ar'; @endphp

@section('css')
@include('franchise::partials.select2-css')
<style>
    .fv-page { --fv-line:#ece7d8; --fv-soft:#fbf8ef; --fv-brand: var(--bs-primary, #e9b71f); }
    .fv-page .fv-hero {
        border:1px solid var(--fv-line); border-radius:1.25rem; padding:1.45rem 1.65rem;
        background: radial-gradient(900px 220px at 100% -30%, color-mix(in srgb, var(--fv-brand) 18%, transparent), transparent 58%),
            linear-gradient(160deg, #fff 0%, var(--fv-soft) 100%);
        margin-bottom:1.25rem;
    }
    .fv-page .fv-card { border:1px solid var(--fv-line); border-radius:1.15rem; background:#fff; padding:1.4rem; }
    .fv-open-item { border:1px solid var(--fv-line); border-radius:.85rem; padding:.85rem 1rem; background:#fffdf8; }
    .fv-page .select2-container { max-width: 100%; }
    .fv-page .select2-container .select2-selection--single {
        min-height: 38px; height: 38px; border: 1px solid var(--fv-line); border-radius: .65rem;
        display: flex; align-items: center;
    }
    .fv-page .select2-container--default .select2-selection--single .select2-selection__rendered {
        font-size: .9rem; line-height: 36px; padding-inline: .75rem;
    }
    .fv-page .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px; }
    .fv-page .select2-dropdown { font-size: .85rem; border-color: var(--fv-line); }
    .fv-page .select2-results__option { padding: .4rem .7rem; }
</style>
@endsection

@section('content')
<div class="container-fluid py-3 fv-page franchise-select2-scope" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    <div class="fv-hero">
        <h1 class="fs-2 fw-bolder text-gray-900 mb-0">{{ $startTitle }}</h1>
    </div>

    <form method="post" action="{{ route($vr['store']) }}" class="fv-card" id="fvStartForm">
        @csrf
        <div class="row g-5">
            @if ($isFranchisee ?? false)
                <input type="hidden" name="franchise_company_id" id="franchise_company_id" value="{{ (int) $prefillCompany }}">
                <div class="col-12 col-md-6 col-lg-5">
                    <label class="form-label fw-bold required">{{ __('franchise::lang.visit_select_branch') }}</label>
                    <select name="establishment_id" id="establishment_id" class="form-select form-select-sm" required>
                        <option value="">{{ __('franchise::lang.visit_select_branch_placeholder') }}</option>
                    </select>
                    <div class="form-text">{{ __('franchise::lang.visit_select_branch_hint') }}</div>
                </div>
            @else
                <div class="col-md-6">
                    <label class="form-label fw-bold required">{{ __('franchise::lang.visit_select_franchisee') }}</label>
                    <select name="franchise_company_id" id="franchise_company_id" class="form-select form-select-sm" required>
                        <option value="">—</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}" @selected((int) $prefillCompany === (int) $company->id)>{{ $company->name_ar }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold required">{{ __('franchise::lang.visit_select_branch') }}</label>
                    <select name="establishment_id" id="establishment_id" class="form-select form-select-sm" required>
                        <option value="">{{ __('franchise::lang.visit_select_branch_placeholder') }}</option>
                    </select>
                </div>
            @endif
        </div>

        <div class="mt-8">
            <div class="fw-bold mb-3">{{ __('franchise::lang.visit_open_followups') }}</div>
            <div id="openItemsBox" class="d-flex flex-column gap-3"></div>
        </div>

        <div class="d-flex flex-wrap justify-content-between gap-3 mt-8">
            <a href="{{ route($vr['index']) }}" class="btn btn-light">{{ __('franchise::lang.visit_back_list') }}</a>
            <button type="submit" class="btn btn-primary" id="startBtn" disabled>
                <i class="ki-outline ki-check fs-3"></i> {{ $startCta }}
            </button>
        </div>
    </form>
</div>
@endsection

@section('script')
<script>
(function () {
    const company = document.getElementById('franchise_company_id');
    const branch = document.getElementById('establishment_id');
    const startBtn = document.getElementById('startBtn');
    const openBox = document.getElementById('openItemsBox');
    const prefillBranch = @json($prefillBranch);
    const emptyOpen = @json(__('franchise::lang.visit_open_followups_empty'));
    const url = @json(route($vr['establishments']));
    const branchPlaceholder = @json(__('franchise::lang.visit_select_branch_placeholder'));
    const companyPlaceholder = @json(__('franchise::lang.visit_select_franchisee'));
    const isRtl = @json($isRtl);
    const $ = window.jQuery;

    function initSelect2(el, placeholder) {
        if (!$ || !el || el.tagName !== 'SELECT' || !$.fn.select2) return;
        const $el = $(el);
        if ($el.hasClass('select2-hidden-accessible')) $el.select2('destroy');
        $el.select2({
            width: '100%',
            dir: isRtl ? 'rtl' : 'ltr',
            placeholder: placeholder,
            allowClear: true,
            minimumResultsForSearch: 6,
        });
    }

    function toggleStart() {
        startBtn.disabled = !(company.value && branch.value);
    }

    function renderOpen(items) {
        if (!items || !items.length) {
            openBox.innerHTML = '<div class="text-muted fs-7">' + emptyOpen + '</div>';
            return;
        }
        openBox.innerHTML = items.map(function (item) {
            const crit = item.is_critical ? '<span class="badge badge-light-danger ms-2">{{ __('franchise::lang.visit_critical') }}</span>' : '';
            const notes = item.notes ? '<div class="text-muted fs-8 mt-1">' + item.notes + '</div>' : '';
            return '<div class="fv-open-item"><div class="fw-semibold">' + item.label_ar + crit + '</div>' + notes + '</div>';
        }).join('');
    }

    function loadBranches(selectEst) {
        branch.innerHTML = '<option value="">' + branchPlaceholder + '</option>';
        renderOpen([]);
        if (!company.value) { toggleStart(); return; }
        fetch(url + '?franchise_company_id=' + encodeURIComponent(company.value) + (selectEst ? '&establishment_id=' + selectEst : ''), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(r => r.json()).then(function (json) {
            (json.data || []).forEach(function (row) {
                const opt = document.createElement('option');
                opt.value = row.id;
                opt.textContent = row.name || row.name_en || ('#' + row.id);
                if (String(row.id) === String(selectEst)) opt.selected = true;
                branch.appendChild(opt);
            });
            initSelect2(branch, branchPlaceholder);
            toggleStart();
            if (branch.value) loadOpen();
        });
    }

    function loadOpen() {
        if (!company.value || !branch.value) { renderOpen([]); return; }
        fetch(url + '?franchise_company_id=' + encodeURIComponent(company.value) + '&establishment_id=' + encodeURIComponent(branch.value), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(r => r.json()).then(function (json) {
            renderOpen(json.open_items || []);
        });
    }

    function onChange(el, fn) {
        if ($ && el) $(el).on('change', fn);
        else if (el) el.addEventListener('change', fn);
    }

    if (company && company.tagName === 'SELECT') {
        initSelect2(company, companyPlaceholder);
        onChange(company, function () { loadBranches(null); });
    }
    initSelect2(branch, branchPlaceholder);
    onChange(branch, function () { toggleStart(); loadOpen(); });

    if (company.value) loadBranches(prefillBranch);
    else renderOpen([]);
    toggleStart();
})();
</script>
@endsection
