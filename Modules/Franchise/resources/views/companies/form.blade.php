@extends('layouts.app')

@section('title', $mode === 'edit' ? __('franchise::lang.edit_franchisee') : __('franchise::lang.add_new'))

@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
    $cities = ['riyadh', 'jeddah', 'dammam', 'khobar', 'dhahran', 'medina', 'mecca', 'taif', 'tabuk', 'hail', 'qassim', 'buraidah', 'unaizah', 'abha', 'khamis_mushait', 'jizan', 'najran', 'al_jouf', 'arar', 'jubail', 'yanbu'];
    $formAction = $mode === 'edit'
        ? route('franchise.companies.update', $company->id)
        : route('franchise.companies.store');
    $backUrl = $mode === 'edit'
        ? route('franchise.companies.show', $company->id)
        : route('franchise.companies.index');

    $nameAr = old('name_ar', $mode === 'edit' ? $company->name_ar : '');
    $nameEn = old('name_en', $mode === 'edit' ? $company->name_en : '');
    $city = old('city', $mode === 'edit' ? $company->city : '');
    $street = old('street', $mode === 'edit' ? $company->street : '');
    $nationalAddress = old('national_address', $mode === 'edit' ? $company->national_address : '');
    $vatNo = old('vat_no', $mode === 'edit' ? $company->vat_no : '');
    $mobile = old('mobile', $mode === 'edit' ? $company->mobile : '');
    $tel = old('tel', $mode === 'edit' ? $company->tel : '');
    $email = old('email', $mode === 'edit' ? $company->email : '');
    $account = old('account', $mode === 'edit' ? $company->account : '');
    $productPermission = old('product_permission', $mode === 'edit' ? ($company->product_permission ?: 'absolute') : 'absolute');

    $displaySeed = $isRtl ? ($nameAr ?: $nameEn) : ($nameEn ?: $nameAr);
    $initial = $displaySeed !== '' ? mb_substr($displaySeed, 0, 1) : 'ف';

    $permissionOptions = [
        'absolute' => [
            'title' => __('franchise::lang.permission_absolute'),
            'hint' => __('franchise::lang.permission_absolute_hint'),
            'icon' => 'ki-check-circle',
        ],
        'request' => [
            'title' => __('franchise::lang.permission_request'),
            'hint' => __('franchise::lang.permission_request_hint'),
            'icon' => 'ki-message-text-2',
        ],
        'denied' => [
            'title' => __('franchise::lang.permission_denied'),
            'hint' => __('franchise::lang.permission_denied_hint'),
            'icon' => 'ki-cross-circle',
        ],
    ];
@endphp

@section('css')
@include('franchise::partials.select2-css')
@include('franchise::companies.partials.form-styles')
@endsection

@section('content')
<div class="container-fluid py-3 franchise-company-form franchise-select2-scope" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    <div class="fcf-hero">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="text-muted fw-semibold fs-7 mb-1">{{ __('franchise::lang.franchisee') }}</div>
                <h1 class="fs-2x fw-bolder text-gray-900 mb-2">
                    {{ $mode === 'edit' ? __('franchise::lang.edit_franchisee') : __('franchise::lang.add_new') }}
                </h1>
                <p class="text-muted mb-0 fs-6">{{ __('franchise::lang.franchisee_form_page_hint') }}</p>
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

    <form id="franchise_company_form" method="POST" action="{{ $formAction }}" novalidate>
        @csrf
        @if ($mode === 'edit')
            @method('PUT')
        @endif

        <div class="fcf-layout">
            <div>
                <div class="fcf-section">
                    <div class="fcf-section-head">
                        <div class="fcf-section-icon"><i class="ki-outline ki-badge fs-2"></i></div>
                        <div>
                            <h2 class="fcf-section-title">{{ __('franchise::lang.franchisee_identity_section') }}</h2>
                            <p class="fcf-section-hint">{{ __('franchise::lang.franchisee_identity_section_hint') }}</p>
                        </div>
                    </div>
                    <div class="row g-5">
                        <div class="col-md-6 fcf-field">
                            <label class="required fs-6 fw-semibold mb-2" for="name_ar">{{ __('franchise::lang.franchisee_name_ar') }}</label>
                            <input type="text" class="form-control form-control-solid" name="name_ar" id="name_ar"
                                   value="{{ $nameAr }}" required autocomplete="organization">
                        </div>
                        <div class="col-md-6 fcf-field">
                            <label class="required fs-6 fw-semibold mb-2" for="name_en">{{ __('franchise::lang.franchisee_name_en') }}</label>
                            <input type="text" class="form-control form-control-solid" name="name_en" id="name_en"
                                   value="{{ $nameEn }}" required autocomplete="organization">
                        </div>
                        <div class="col-md-6 fcf-field">
                            <label class="required fs-6 fw-semibold mb-2" for="vat_no">{{ __('franchise::lang.vat_no') }}</label>
                            <input type="text" class="form-control form-control-solid" name="vat_no" id="vat_no"
                                   value="{{ $vatNo }}" required inputmode="numeric">
                        </div>
                    </div>
                </div>

                <div class="fcf-section">
                    <div class="fcf-section-head">
                        <div class="fcf-section-icon"><i class="ki-outline ki-geolocation fs-2"></i></div>
                        <div>
                            <h2 class="fcf-section-title">{{ __('franchise::lang.franchisee_location_section') }}</h2>
                            <p class="fcf-section-hint">{{ __('franchise::lang.franchisee_location_section_hint') }}</p>
                        </div>
                    </div>
                    <div class="row g-5">
                        <div class="col-md-4 fcf-field">
                            <label class="required fs-6 fw-semibold mb-2" for="city">{{ __('franchise::lang.city') }}</label>
                            <select name="city" id="city" class="form-select form-select-solid" data-control="select2"
                                    data-placeholder="{{ __('franchise::lang.city') }}" data-allow-clear="true" required>
                                <option></option>
                                @foreach ($cities as $cityKey)
                                    <option value="{{ $cityKey }}" @selected($city === $cityKey)>
                                        {{ __('franchise::lang.cities.' . $cityKey) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 fcf-field">
                            <label class="fs-6 fw-semibold mb-2" for="street">{{ __('franchise::lang.street') }}</label>
                            <input type="text" class="form-control form-control-solid" name="street" id="street"
                                   value="{{ $street }}">
                        </div>
                        <div class="col-md-4 fcf-field">
                            <label class="fs-6 fw-semibold mb-2" for="national_address">{{ __('franchise::lang.national_address') }}</label>
                            <input type="text" class="form-control form-control-solid" name="national_address" id="national_address"
                                   value="{{ $nationalAddress }}">
                        </div>
                    </div>
                </div>

                <div class="fcf-section">
                    <div class="fcf-section-head">
                        <div class="fcf-section-icon"><i class="ki-outline ki-sms fs-2"></i></div>
                        <div>
                            <h2 class="fcf-section-title">{{ __('franchise::lang.franchisee_contact_section') }}</h2>
                            <p class="fcf-section-hint">{{ __('franchise::lang.franchisee_contact_section_hint') }}</p>
                        </div>
                    </div>
                    <div class="row g-5">
                        <div class="col-md-4 fcf-field">
                            <label class="required fs-6 fw-semibold mb-2" for="mobile">{{ __('franchise::lang.mobile') }}</label>
                            <input type="text" class="form-control form-control-solid" name="mobile" id="mobile"
                                   value="{{ $mobile }}" required inputmode="tel">
                        </div>
                        <div class="col-md-4 fcf-field">
                            <label class="fs-6 fw-semibold mb-2" for="tel">{{ __('franchise::lang.tel') }}</label>
                            <input type="text" class="form-control form-control-solid" name="tel" id="tel"
                                   value="{{ $tel }}" inputmode="tel">
                        </div>
                        <div class="col-md-4 fcf-field">
                            <label class="required fs-6 fw-semibold mb-2" for="email">{{ __('franchise::lang.email') }}</label>
                            <input type="email" class="form-control form-control-solid" name="email" id="email"
                                   value="{{ $email }}" required autocomplete="email">
                        </div>
                    </div>
                </div>

                <div class="fcf-section">
                    <div class="fcf-section-head">
                        <div class="fcf-section-icon"><i class="ki-outline ki-setting-3 fs-2"></i></div>
                        <div>
                            <h2 class="fcf-section-title">{{ __('franchise::lang.franchisee_commercial_section') }}</h2>
                            <p class="fcf-section-hint">{{ __('franchise::lang.franchisee_commercial_section_hint') }}</p>
                        </div>
                    </div>
                    <div class="row g-5">
                        <div class="col-12 fcf-field">
                            <label class="required fs-6 fw-semibold mb-2" for="account">{{ __('franchise::lang.accounting_account') }}</label>
                            <select name="account" id="account" class="form-select form-select-solid" data-control="select2"
                                    data-placeholder="{{ __('franchise::lang.accounting_account') }}" required>
                                <option></option>
                                @foreach ($accounts as $acc)
                                    <option value="{{ $acc->id }}" @selected((string) $account === (string) $acc->id)>
                                        {{ $acc->name_ar }}@if ($acc->gl_code) — {{ $acc->gl_code }}@endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="required fs-6 fw-semibold mb-3 d-block">{{ __('franchise::lang.product_permission') }}</label>
                            <div class="fcf-perm-grid" id="product_permission_cards">
                                @foreach ($permissionOptions as $value => $opt)
                                    <label class="fcf-perm-card {{ $productPermission === $value ? 'is-active' : '' }}" data-perm="{{ $value }}">
                                        <input type="radio" name="product_permission" value="{{ $value }}"
                                               @checked($productPermission === $value) required>
                                        <div class="perm-title">
                                            <span class="perm-dot"></span>
                                            <i class="ki-outline {{ $opt['icon'] }} fs-5"></i>
                                            {{ $opt['title'] }}
                                        </div>
                                        <div class="perm-desc">{{ $opt['hint'] }}</div>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <div class="fcf-actions">
                    <a href="{{ $backUrl }}" class="btn btn-light">{{ __('franchise::lang.cancel') }}</a>
                    <button type="submit" class="btn btn-primary" id="franchise_company_submit">
                        <span class="indicator-label">{{ __('franchise::lang.save') }}</span>
                        <span class="indicator-progress d-none">{{ __('franchise::lang.please_wait') }}
                            <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                        </span>
                    </button>
                </div>
            </div>

            <aside class="fcf-preview" aria-live="polite">
                <div class="fcf-preview-label">{{ __('franchise::lang.franchisee_live_preview') }}</div>
                <div class="fcf-preview-avatar" id="preview_avatar">{{ $initial }}</div>
                <div class="fcf-preview-name" id="preview_name">
                    {{ $displaySeed !== '' ? $displaySeed : __('franchise::lang.franchisee_preview_placeholder') }}
                </div>
                <div class="fcf-preview-sub" id="preview_city">
                    @if ($city)
                        {{ __('franchise::lang.cities.' . $city) }}
                    @else
                        {{ __('franchise::lang.franchisee_preview_city') }}
                    @endif
                </div>
                <div class="fcf-preview-chips">
                    <span class="fcf-chip {{ $vatNo ? '' : 'muted' }}" id="preview_vat">
                        <i class="ki-outline ki-document fs-6"></i>
                        <span id="preview_vat_text">{{ $vatNo ?: __('franchise::lang.vat_no') }}</span>
                    </span>
                    <span class="fcf-chip" id="preview_perm">
                        <i class="ki-outline ki-shield-tick fs-6"></i>
                        <span id="preview_perm_text">{{ $permissionOptions[$productPermission]['title'] ?? '' }}</span>
                    </span>
                </div>
                <div class="fcf-preview-meta">
                    <div class="row-item">
                        <span class="k">{{ __('franchise::lang.mobile') }}</span>
                        <span class="v" id="preview_mobile">{{ $mobile ?: '—' }}</span>
                    </div>
                    <div class="row-item">
                        <span class="k">{{ __('franchise::lang.email') }}</span>
                        <span class="v" id="preview_email">{{ $email ?: '—' }}</span>
                    </div>
                    <div class="row-item">
                        <span class="k">{{ __('franchise::lang.street') }}</span>
                        <span class="v" id="preview_street">{{ $street ?: '—' }}</span>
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
    const PLACEHOLDER = @json(__('franchise::lang.franchisee_preview_placeholder'));
    const CITY_PLACEHOLDER = @json(__('franchise::lang.franchisee_preview_city'));
    const VAT_LABEL = @json(__('franchise::lang.vat_no'));
    const CITY_LABELS = @json(collect($cities)->mapWithKeys(fn ($k) => [$k => __('franchise::lang.cities.' . $k)])->all());
    const PERM_LABELS = @json(collect($permissionOptions)->mapWithKeys(fn ($opt, $k) => [$k => $opt['title']])->all());

    const nameAr = document.getElementById('name_ar');
    const nameEn = document.getElementById('name_en');
    const city = document.getElementById('city');
    const street = document.getElementById('street');
    const vatNo = document.getElementById('vat_no');
    const mobile = document.getElementById('mobile');
    const email = document.getElementById('email');
    const form = document.getElementById('franchise_company_form');
    const submitBtn = document.getElementById('franchise_company_submit');

    function pickName() {
        const ar = (nameAr?.value || '').trim();
        const en = (nameEn?.value || '').trim();
        return IS_RTL ? (ar || en) : (en || ar);
    }

    function pulseAvatar() {
        const el = document.getElementById('preview_avatar');
        if (!el) return;
        el.classList.add('is-pulse');
        window.clearTimeout(pulseAvatar._t);
        pulseAvatar._t = window.setTimeout(function () {
            el.classList.remove('is-pulse');
        }, 220);
    }

    function refreshPreview() {
        const name = pickName();
        const initial = name ? name.charAt(0) : (IS_RTL ? 'ف' : 'F');
        const cityVal = city?.value || '';
        const vat = (vatNo?.value || '').trim();
        const perm = form?.querySelector('input[name="product_permission"]:checked')?.value || 'absolute';

        document.getElementById('preview_avatar').textContent = initial;
        document.getElementById('preview_name').textContent = name || PLACEHOLDER;
        document.getElementById('preview_city').textContent = cityVal ? (CITY_LABELS[cityVal] || cityVal) : CITY_PLACEHOLDER;
        document.getElementById('preview_vat_text').textContent = vat || VAT_LABEL;
        document.getElementById('preview_vat').classList.toggle('muted', !vat);
        document.getElementById('preview_perm_text').textContent = PERM_LABELS[perm] || perm;
        document.getElementById('preview_mobile').textContent = (mobile?.value || '').trim() || '—';
        document.getElementById('preview_email').textContent = (email?.value || '').trim() || '—';
        document.getElementById('preview_street').textContent = (street?.value || '').trim() || '—';
    }

    [nameAr, nameEn, vatNo, mobile, email, street].forEach(function (el) {
        el?.addEventListener('input', function () {
            refreshPreview();
            if (el === nameAr || el === nameEn) pulseAvatar();
        });
    });

    $(city).on('change', refreshPreview);

    document.getElementById('product_permission_cards')?.addEventListener('change', function (e) {
        const input = e.target;
        if (!input || input.name !== 'product_permission') return;
        document.querySelectorAll('.fcf-perm-card').forEach(function (card) {
            card.classList.toggle('is-active', card.getAttribute('data-perm') === input.value);
        });
        refreshPreview();
    });

    form?.addEventListener('submit', function () {
        if (!submitBtn) return;
        submitBtn.disabled = true;
        submitBtn.querySelector('.indicator-label')?.classList.add('d-none');
        submitBtn.querySelector('.indicator-progress')?.classList.remove('d-none');
    });

    refreshPreview();
})();
</script>
@endsection
