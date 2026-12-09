@extends('layouts.app')

@section('title', $mode === 'edit' ? __('franchise::lang.edit_branch') : __('franchise::lang.add_new_branch'))

@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
    $formAction = $mode === 'edit'
        ? route('franchise.branches.update', $branch->id)
        : route('franchise.branches.store');
    $backUrl = route('franchise.branches.index');

    $franchiseId = old('franchise_id', $mode === 'edit' ? $branch->franchise_id : ($preselectFranchiseId ?? ''));
    $code = old('code', $mode === 'edit' ? $branch->code : '');
    $name = old('name', $mode === 'edit' ? $branch->name : '');
    $nameEn = old('name_en', $mode === 'edit' ? $branch->name_en : '');
    $city = old('city', $mode === 'edit' ? $branch->city : '');
    $region = old('region', $mode === 'edit' ? $branch->region : '');
    $address = old('address', $mode === 'edit' ? $branch->address : '');
    $contact = old('contact_details', $mode === 'edit' ? $branch->contact_details : '');
    $theme = old('theme', $mode === 'edit' ? ($branch->theme ?: '#e9b71f') : '#e9b71f');
    $isActive = (string) old('is_active', $mode === 'edit' ? ((int) $branch->is_active) : 1);

    $displaySeed = $isRtl ? ($name ?: $nameEn) : ($nameEn ?: $name);
    $initial = $displaySeed !== '' ? mb_substr($displaySeed, 0, 1) : 'ف';

    $franchiseOptions = collect($franchises ?? [])->map(function ($f) use ($isRtl) {
        return [
            'id' => (int) $f['id'],
            'name' => $isRtl ? ($f['name_ar'] ?: $f['name_en']) : ($f['name_en'] ?: $f['name_ar']),
            'name_ar' => $f['name_ar'],
            'name_en' => $f['name_en'],
            'city' => $f['city'] ?? '',
            'city_label' => $f['city_label'] ?? ($f['city'] ?? ''),
            'unite_no' => (int) ($f['unite_no'] ?? 0),
            'branches_count' => (int) ($f['branches_count'] ?? 0),
            'remaining' => (int) ($f['remaining'] ?? 0),
        ];
    })->values();

    $selectedFranchise = $franchiseOptions->firstWhere('id', (int) $franchiseId);
    if ($mode === 'edit' && ! $selectedFranchise && $ownedFranchise) {
        $selectedFranchise = [
            'id' => (int) $ownedFranchise['id'],
            'name' => $isRtl ? ($ownedFranchise['name_ar'] ?: $ownedFranchise['name_en']) : ($ownedFranchise['name_en'] ?: $ownedFranchise['name_ar']),
            'city' => $ownedFranchise['city'] ?? '',
            'city_label' => $ownedFranchise['city_label'] ?? '',
            'unite_no' => (int) ($ownedFranchise['unite_no'] ?? 0),
            'branches_count' => (int) ($ownedFranchise['branches_count'] ?? 0),
            'remaining' => (int) ($ownedFranchise['remaining'] ?? 0),
        ];
    }
@endphp

@section('css')
@include('franchise::partials.select2-css')
@include('franchise::branches.partials.form-styles')
@endsection

@section('content')
<div class="container-fluid py-3 franchise-branch-form franchise-select2-scope" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    <div class="fbf-hero">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="text-muted fw-semibold fs-7 mb-1">{{ __('franchise::lang.branches_mgmt') }}</div>
                <h1 class="fs-2x fw-bolder text-gray-900 mb-2">
                    {{ $mode === 'edit' ? __('franchise::lang.edit_branch') : __('franchise::lang.add_new_branch') }}
                </h1>
                <p class="text-muted mb-0 fs-6">{{ __('franchise::lang.branch_form_page_hint') }}</p>
            </div>
            <a href="{{ $backUrl }}" class="btn btn-light">
                <i class="ki-outline ki-arrow-{{ $isRtl ? 'left' : 'right' }} fs-3 me-1"></i>
                {{ __('franchise::lang.back') }}
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger mb-5">
            <div class="fw-bold mb-2">{{ __('franchise::lang.error') }}</div>
            <ul class="mb-0 ps-4">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger mb-5">{{ session('error') }}</div>
    @endif

    @if ($mode === 'create' && $franchiseOptions->isEmpty())
        <div class="alert alert-warning mb-5">
            {{ __('franchise::lang.branch_no_capacity_hint') }}
        </div>
    @endif

    <form id="franchise_branch_form" method="POST" action="{{ $formAction }}" enctype="multipart/form-data" novalidate>
        @csrf
        @if ($mode === 'edit')
            @method('PUT')
        @endif

        <div class="fbf-layout">
            <div>
                <div class="fbf-section">
                    <div class="fbf-section-head">
                        <div class="fbf-section-icon"><i class="ki-outline ki-shop fs-2"></i></div>
                        <div>
                            <h2 class="fbf-section-title">{{ __('franchise::lang.branch_franchisee_section') }}</h2>
                            <p class="fbf-section-hint">{{ __('franchise::lang.branch_franchisee_section_hint') }}</p>
                        </div>
                    </div>

                    @if ($mode === 'create')
                        <div class="fv-row">
                            <label class="required fs-6 fw-semibold mb-2" for="franchise_id">{{ __('franchise::lang.franchisee') }}</label>
                            <select name="franchise_id" id="franchise_id" class="form-select form-select-solid" data-control="select2"
                                    data-placeholder="{{ __('franchise::lang.select') }}" required
                                    @disabled($franchiseOptions->isEmpty())>
                                <option></option>
                                @foreach ($franchiseOptions as $f)
                                    <option value="{{ $f['id'] }}"
                                            data-city="{{ $f['city'] }}"
                                            data-city-label="{{ $f['city_label'] }}"
                                            data-unite="{{ $f['unite_no'] }}"
                                            data-count="{{ $f['branches_count'] }}"
                                            data-remaining="{{ $f['remaining'] }}"
                                            @selected((string) $franchiseId === (string) $f['id'])>
                                        {{ $f['name'] }}
                                        — {{ __('franchise::lang.branch_quota_option', ['used' => $f['branches_count'], 'max' => $f['unite_no']]) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" name="franchise_id" value="{{ $branch->franchise_id }}">
                        <div class="fbf-status-toggle mb-0">
                            <div>
                                <div class="fw-bold text-gray-900">{{ $selectedFranchise['name'] ?? '—' }}</div>
                                <div class="text-muted fs-7 fw-semibold mt-1">{{ __('franchise::lang.branch_franchisee_locked_hint') }}</div>
                            </div>
                            <span class="badge badge-light-primary fw-bold px-3 py-2">#{{ $branch->franchise_id }}</span>
                        </div>
                    @endif

                    <div class="fbf-quota {{ $selectedFranchise ? '' : 'd-none' }}" id="branch_quota_box">
                        <div class="fbf-quota-top">
                            <div class="fbf-quota-label">{{ __('franchise::lang.branch_quota_title') }}</div>
                            <div class="fbf-quota-count" id="branch_quota_count">
                                @if ($selectedFranchise)
                                    {{ $selectedFranchise['branches_count'] }} / {{ $selectedFranchise['unite_no'] }}
                                @endif
                            </div>
                        </div>
                        <div class="fbf-quota-bar">
                            @php
                                $pct = 0;
                                if ($selectedFranchise && $selectedFranchise['unite_no'] > 0) {
                                    $pct = min(100, round(($selectedFranchise['branches_count'] / $selectedFranchise['unite_no']) * 100));
                                }
                            @endphp
                            <div class="fbf-quota-fill {{ $pct >= 100 ? 'is-full' : '' }}" id="branch_quota_fill" style="width: {{ $pct }}%"></div>
                        </div>
                        <div class="fbf-quota-hint" id="branch_quota_hint">
                            @if ($selectedFranchise)
                                {{ __('franchise::lang.branch_quota_remaining', ['count' => max(0, $selectedFranchise['remaining'])]) }}
                            @endif
                        </div>
                    </div>
                </div>

                <div class="fbf-section">
                    <div class="fbf-section-head">
                        <div class="fbf-section-icon"><i class="ki-outline ki-barcode fs-2"></i></div>
                        <div>
                            <h2 class="fbf-section-title">{{ __('franchise::lang.branch_identity_section') }}</h2>
                            <p class="fbf-section-hint">{{ __('franchise::lang.branch_identity_section_hint') }}</p>
                        </div>
                    </div>
                    <div class="row g-5">
                        <div class="col-md-4">
                            <label class="required fs-6 fw-semibold mb-2" for="code">{{ __('franchise::lang.branch_code') }}</label>
                            <input type="text" class="form-control form-control-solid" name="code" id="code"
                                   value="{{ $code }}" required autocomplete="off">
                        </div>
                        <div class="col-md-4">
                            <label class="required fs-6 fw-semibold mb-2" for="name">{{ __('franchise::lang.name_ar') }}</label>
                            <input type="text" class="form-control form-control-solid" name="name" id="name"
                                   value="{{ $name }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="required fs-6 fw-semibold mb-2" for="name_en">{{ __('franchise::lang.name_en') }}</label>
                            <input type="text" class="form-control form-control-solid" name="name_en" id="name_en"
                                   value="{{ $nameEn }}" required>
                        </div>
                    </div>
                </div>

                <div class="fbf-section">
                    <div class="fbf-section-head">
                        <div class="fbf-section-icon"><i class="ki-outline ki-geolocation fs-2"></i></div>
                        <div>
                            <h2 class="fbf-section-title">{{ __('franchise::lang.branch_location_section') }}</h2>
                            <p class="fbf-section-hint">{{ __('franchise::lang.branch_location_section_hint') }}</p>
                        </div>
                    </div>
                    <div class="row g-5">
                        <div class="col-md-4">
                            <label class="required fs-6 fw-semibold mb-2" for="city">{{ __('franchise::lang.city') }}</label>
                            <input type="text" class="form-control form-control-solid" name="city" id="city"
                                   value="{{ $city }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="fs-6 fw-semibold mb-2" for="region">{{ __('franchise::lang.region') }}</label>
                            <input type="text" class="form-control form-control-solid" name="region" id="region"
                                   value="{{ $region }}">
                        </div>
                        <div class="col-md-4">
                            <label class="fs-6 fw-semibold mb-2" for="contact_details">{{ __('franchise::lang.contact') }}</label>
                            <input type="text" class="form-control form-control-solid" name="contact_details" id="contact_details"
                                   value="{{ $contact }}">
                        </div>
                        <div class="col-12">
                            <label class="fs-6 fw-semibold mb-2" for="address">{{ __('franchise::lang.address') }}</label>
                            <textarea class="form-control form-control-solid" name="address" id="address" rows="3">{{ $address }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="fbf-section">
                    <div class="fbf-section-head">
                        <div class="fbf-section-icon"><i class="ki-outline ki-color-swatch fs-2"></i></div>
                        <div>
                            <h2 class="fbf-section-title">{{ __('franchise::lang.branch_ops_section') }}</h2>
                            <p class="fbf-section-hint">{{ __('franchise::lang.branch_ops_section_hint') }}</p>
                        </div>
                    </div>
                    <div class="row g-5 align-items-end">
                        <div class="col-md-4">
                            <label class="fs-6 fw-semibold mb-2" for="theme">{{ __('franchise::lang.theme') }}</label>
                            <input type="color" class="form-control form-control-solid form-control-color w-100 h-45px"
                                   name="theme" id="theme" value="{{ $theme }}">
                        </div>
                        @if ($mode === 'edit')
                            <div class="col-md-8">
                                <div class="fbf-status-toggle">
                                    <div>
                                        <div class="fw-bold text-gray-900">{{ __('franchise::lang.branch_active_label') }}</div>
                                        <div class="text-muted fs-7 fw-semibold mt-1">{{ __('franchise::lang.branch_active_hint') }}</div>
                                    </div>
                                    <div class="form-check form-switch form-check-custom form-check-solid">
                                        <input class="form-check-input" type="checkbox" value="1" id="is_active_switch"
                                               @checked((string) $isActive === '1')>
                                        <input type="hidden" name="is_active" id="is_active" value="{{ (string) $isActive === '1' ? 1 : 0 }}">
                                    </div>
                                </div>
                            </div>
                        @else
                            <input type="hidden" name="is_active" value="1">
                        @endif
                    </div>
                </div>

                <div class="fbf-actions">
                    <a href="{{ $backUrl }}" class="btn btn-light">{{ __('franchise::lang.cancel') }}</a>
                    <button type="submit" class="btn btn-primary" id="franchise_branch_submit"
                            @disabled($mode === 'create' && $franchiseOptions->isEmpty())>
                        <span class="indicator-label">{{ __('franchise::lang.save') }}</span>
                        <span class="indicator-progress d-none">{{ __('franchise::lang.please_wait') }}
                            <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                        </span>
                    </button>
                </div>
            </div>

            <aside class="fbf-preview" aria-live="polite">
                <div class="fbf-preview-label">{{ __('franchise::lang.branch_live_preview') }}</div>
                <div class="fbf-preview-mark" id="preview_mark" style="--preview-theme: {{ $theme }}">{{ $initial }}</div>
                <div class="fbf-preview-name" id="preview_name">
                    {{ $displaySeed !== '' ? $displaySeed : __('franchise::lang.branch_preview_placeholder') }}
                </div>
                <div class="fbf-preview-sub" id="preview_franchise">
                    {{ $selectedFranchise['name'] ?? __('franchise::lang.branch_preview_franchisee') }}
                </div>
                <div class="fbf-preview-chips">
                    <span class="fbf-chip {{ $code ? '' : 'muted' }}" id="preview_code_chip">
                        <i class="ki-outline ki-barcode fs-6"></i>
                        <span id="preview_code">{{ $code ?: __('franchise::lang.branch_code') }}</span>
                    </span>
                    <span class="fbf-chip {{ $city ? '' : 'muted' }}" id="preview_city_chip">
                        <i class="ki-outline ki-geolocation fs-6"></i>
                        <span id="preview_city">{{ $city ?: __('franchise::lang.city') }}</span>
                    </span>
                </div>
                <div class="fbf-preview-meta">
                    <div class="row-item">
                        <span class="k">{{ __('franchise::lang.region') }}</span>
                        <span class="v" id="preview_region">{{ $region ?: '—' }}</span>
                    </div>
                    <div class="row-item">
                        <span class="k">{{ __('franchise::lang.contact') }}</span>
                        <span class="v" id="preview_contact">{{ $contact ?: '—' }}</span>
                    </div>
                    <div class="row-item">
                        <span class="k">{{ __('franchise::lang.status') }}</span>
                        <span class="v" id="preview_status">
                            {{ (string) $isActive === '1' ? __('franchise::lang.active') : __('franchise::lang.inactive') }}
                        </span>
                    </div>
                </div>
            </aside>
        </div>
    </form>
</div>
@endsection

@section('script')
<script>
(function () {
    const IS_RTL = @json($isRtl);
    const MODE = @json($mode);
    const PLACEHOLDER = @json(__('franchise::lang.branch_preview_placeholder'));
    const FRANCHISEE_PLACEHOLDER = @json(__('franchise::lang.branch_preview_franchisee'));
    const CODE_LABEL = @json(__('franchise::lang.branch_code'));
    const CITY_LABEL = @json(__('franchise::lang.city'));
    const ACTIVE_LABEL = @json(__('franchise::lang.active'));
    const INACTIVE_LABEL = @json(__('franchise::lang.inactive'));
    const QUOTA_REMAINING = @json(__('franchise::lang.branch_quota_remaining'));
    const FRANCHISES = @json($franchiseOptions);
    const OWNED = @json($selectedFranchise);

    const form = document.getElementById('franchise_branch_form');
    const franchiseSelect = document.getElementById('franchise_id');
    const code = document.getElementById('code');
    const nameAr = document.getElementById('name');
    const nameEn = document.getElementById('name_en');
    const city = document.getElementById('city');
    const region = document.getElementById('region');
    const contact = document.getElementById('contact_details');
    const theme = document.getElementById('theme');
    const activeSwitch = document.getElementById('is_active_switch');
    const activeHidden = document.getElementById('is_active');
    const submitBtn = document.getElementById('franchise_branch_submit');
    let cityTouched = {{ $city !== '' ? 'true' : 'false' }};

    function findFranchise(id) {
        const nid = Number(id);
        return FRANCHISES.find(function (f) { return Number(f.id) === nid; }) || (OWNED && Number(OWNED.id) === nid ? OWNED : null);
    }

    function pickName() {
        const ar = (nameAr?.value || '').trim();
        const en = (nameEn?.value || '').trim();
        return IS_RTL ? (ar || en) : (en || ar);
    }

    function pulseMark() {
        const el = document.getElementById('preview_mark');
        if (!el) return;
        el.classList.add('is-pulse');
        window.clearTimeout(pulseMark._t);
        pulseMark._t = window.setTimeout(function () { el.classList.remove('is-pulse'); }, 220);
    }

    function updateQuota(meta) {
        const box = document.getElementById('branch_quota_box');
        if (!box) return;
        if (!meta) {
            box.classList.add('d-none');
            return;
        }
        box.classList.remove('d-none');
        const used = Number(meta.branches_count || 0);
        const max = Number(meta.unite_no || 0);
        const remaining = Math.max(0, Number(meta.remaining != null ? meta.remaining : (max - used)));
        const pct = max > 0 ? Math.min(100, Math.round((used / max) * 100)) : 0;
        document.getElementById('branch_quota_count').textContent = used + ' / ' + max;
        const fill = document.getElementById('branch_quota_fill');
        fill.style.width = pct + '%';
        fill.classList.toggle('is-full', pct >= 100);
        document.getElementById('branch_quota_hint').textContent = QUOTA_REMAINING.replace(':count', String(remaining));
    }

    function refreshPreview() {
        const name = pickName();
        const initial = name ? name.charAt(0) : (IS_RTL ? 'ف' : 'B');
        const codeVal = (code?.value || '').trim();
        const cityVal = (city?.value || '').trim();
        const fid = MODE === 'edit'
            ? (OWNED ? OWNED.id : null)
            : (franchiseSelect?.value || null);
        const fr = findFranchise(fid);

        document.getElementById('preview_mark').textContent = initial;
        document.getElementById('preview_mark').style.setProperty('--preview-theme', theme?.value || '#e9b71f');
        document.getElementById('preview_name').textContent = name || PLACEHOLDER;
        document.getElementById('preview_franchise').textContent = fr ? fr.name : FRANCHISEE_PLACEHOLDER;
        document.getElementById('preview_code').textContent = codeVal || CODE_LABEL;
        document.getElementById('preview_code_chip').classList.toggle('muted', !codeVal);
        document.getElementById('preview_city').textContent = cityVal || CITY_LABEL;
        document.getElementById('preview_city_chip').classList.toggle('muted', !cityVal);
        document.getElementById('preview_region').textContent = (region?.value || '').trim() || '—';
        document.getElementById('preview_contact').textContent = (contact?.value || '').trim() || '—';
        const active = activeHidden ? String(activeHidden.value) === '1' : true;
        document.getElementById('preview_status').textContent = active ? ACTIVE_LABEL : INACTIVE_LABEL;
    }

    function onFranchiseChange() {
        const fr = findFranchise(franchiseSelect?.value);
        updateQuota(fr);
        if (fr && !cityTouched && city) {
            city.value = fr.city_label || fr.city || '';
        }
        refreshPreview();
        pulseMark();
    }

    [nameAr, nameEn, code, city, region, contact].forEach(function (el) {
        el?.addEventListener('input', function () {
            if (el === city) cityTouched = true;
            refreshPreview();
            if (el === nameAr || el === nameEn) pulseMark();
        });
    });

    theme?.addEventListener('input', refreshPreview);

    if (franchiseSelect) {
        $(franchiseSelect).on('change', onFranchiseChange);
    }

    activeSwitch?.addEventListener('change', function () {
        if (activeHidden) activeHidden.value = activeSwitch.checked ? '1' : '0';
        refreshPreview();
    });

    form?.addEventListener('submit', function () {
        if (!submitBtn) return;
        submitBtn.disabled = true;
        submitBtn.querySelector('.indicator-label')?.classList.add('d-none');
        submitBtn.querySelector('.indicator-progress')?.classList.remove('d-none');
    });

    updateQuota(findFranchise(MODE === 'edit' ? (OWNED?.id) : franchiseSelect?.value));
    refreshPreview();
})();
</script>
@endsection
