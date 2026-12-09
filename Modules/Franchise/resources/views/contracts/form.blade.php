@extends('layouts.app')

@section('title', $mode === 'edit' ? __('franchise::lang.edit_contract') : __('franchise::lang.add_new_contract'))

@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
    $displayName = $isRtl ? $company->name_ar : ($company->name_en ?: $company->name_ar);
    $idPrefix = $mode === 'edit' ? 'edit_' : 'add_';
    $formAction = $mode === 'edit'
        ? route('franchise.contracts.update', $contract->id)
        : route('franchise.contracts.store');
    $backUrl = route('franchise.companies.show', $company->id);
    $startDate = old('start_date', $mode === 'edit' ? optional($contract->start_date)->format('Y-m-d') : '');
    $duration = old('contract_duration', $mode === 'edit' ? $contract->contract_duration : '');
    $uniteNo = old('unite_no', $mode === 'edit' ? $contract->unite_no : 1);
    $notes = old('notes', $mode === 'edit' ? $contract->notes : '');
    $realityFees = old('reality_fees', $mode === 'edit' ? $contract->reality_fees : 0);
    $feesPayload = old('fees', $fees ?? []);
@endphp

@section('css')
@include('franchise::partials.select2-css')
@include('franchise::contracts.partials.form-styles')
@endsection

@section('content')
<div class="container-fluid py-3 franchise-contract-form franchise-select2-scope" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    <div class="fcf-hero">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="text-muted fw-semibold fs-7 mb-1">{{ $displayName }}</div>
                <h1 class="fs-2x fw-bolder text-gray-900 mb-2">
                    {{ $mode === 'edit' ? __('franchise::lang.edit_contract') : __('franchise::lang.add_new_contract') }}
                </h1>
                <p class="text-muted mb-0 fs-6">{{ __('franchise::lang.contract_form_page_hint') }}</p>
            </div>
            <a href="{{ $backUrl }}" class="btn btn-light">
                <i class="ki-outline ki-arrow-{{ $isRtl ? 'left' : 'right' }} fs-3 me-1"></i>
                {{ __('franchise::lang.back') ?? __('franchise::lang.cancel') }}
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

    <form id="franchise_contract_form" method="POST" action="{{ $formAction }}" enctype="multipart/form-data" novalidate>
        @csrf
        @if ($mode === 'edit')
            @method('PUT')
        @else
            <input type="hidden" name="franchise_id" value="{{ $company->id }}">
        @endif
        {{-- Legacy column kept in sync from Royalty % — not shown to avoid clutter --}}
        <input type="hidden" name="reality_fees" id="contract_reality_fees" value="{{ $realityFees }}">

        <div class="fcf-section">
            <div class="fcf-section-title">{{ __('franchise::lang.contract_basics_section') }}</div>
            <div class="fcf-section-hint">{{ __('franchise::lang.contract_basics_section_hint') }}</div>
            <div class="row g-5">
                <div class="col-md-4">
                    <label class="required fs-6 fw-semibold mb-2" for="contract_start_date">{{ __('franchise::lang.start_date') }}</label>
                    <input type="date" class="form-control form-control-solid" name="start_date" id="contract_start_date"
                           value="{{ $startDate }}" required>
                </div>
                <div class="col-md-4">
                    <label class="required fs-6 fw-semibold mb-2" for="contract_duration">{{ __('franchise::lang.contract_duration') }}</label>
                    <div class="input-group input-group-solid">
                        <input type="number" class="form-control form-control-solid" name="contract_duration" id="contract_duration"
                               min="1" value="{{ $duration }}" required>
                        <span class="input-group-text">{{ __('franchise::lang.months') }}</span>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="required fs-6 fw-semibold mb-2" for="contract_unite_no">{{ __('franchise::lang.unite_no') }}</label>
                    <input type="number" class="form-control form-control-solid" name="unite_no" id="contract_unite_no"
                           min="1" value="{{ $uniteNo }}" required>
                </div>
            </div>
        </div>

        <div class="fcf-section">
            <div class="fcf-section-title">{{ __('franchise::lang.contract_fees_section') }}</div>
            <div class="fcf-section-hint">{{ __('franchise::lang.contract_fees_page_hint') }}</div>
            @include('franchise::companies.partials.contract-fee-fields', ['idPrefix' => $idPrefix])
        </div>

        <div class="fcf-section">
            <details class="fcf-optional">
                <summary class="mb-4">{{ __('franchise::lang.contract_optional_section') }}</summary>
                <div class="row g-5">
                    <div class="col-12">
                        <label class="fs-6 fw-semibold mb-3 d-block">{{ __('franchise::lang.contract_file') }}</label>
                        <div class="dropzone dz-clickable" style="padding: 8px 1.75rem;" id="kt_contract_file_dropzone"
                             role="button" tabindex="0">
                            <div class="dz-message needsclick">
                                <i class="ki-outline ki-file-up fs-2hx text-primary mx-2"></i>
                                <div class="ms-4" style="text-align: justify">
                                    <h3 class="fw-bold text-gray-900 mb-1 fs-6">{{ __('franchise::lang.contract_file_upload_title') }}</h3>
                                    <span id="contract_file_upload_instructions" class="fw-semibold fs-6 text-muted">
                                        {{ __('franchise::lang.contract_file_upload_hint') }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <input type="file" id="contract_file" name="contract_file" class="d-none"
                               accept=".pdf,.jpg,.png,application/pdf,image/jpeg,image/png">
                        @if ($mode === 'edit' && $contract->contract_file)
                            <div class="text-muted fs-8 mt-3">
                                <a href="{{ asset('storage/'.$contract->contract_file) }}" target="_blank" class="text-primary fw-semibold">
                                    {{ __('franchise::lang.view_file') }}
                                </a>
                                <span class="mx-2">·</span>
                                <span>{{ __('franchise::lang.keep_current_file') }}</span>
                            </div>
                        @endif
                    </div>
                    <div class="col-12">
                        <label class="fs-6 fw-semibold mb-2" for="contract_notes">{{ __('franchise::lang.notes') }}</label>
                        <textarea class="form-control form-control-solid" name="notes" id="contract_notes" rows="3"
                                  placeholder="{{ __('franchise::lang.contract_notes_placeholder') }}">{{ $notes }}</textarea>
                    </div>
                </div>
            </details>
        </div>

        <div class="fcf-actions">
            <a href="{{ $backUrl }}" class="btn btn-light">{{ __('franchise::lang.cancel') }}</a>
            <button type="submit" class="btn btn-primary" id="franchise_contract_submit">
                <span class="indicator-label">{{ __('franchise::lang.save') }}</span>
                <span class="indicator-progress d-none">{{ __('franchise::lang.please_wait') }}
                    <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                </span>
            </button>
        </div>
    </form>
</div>
@endsection

@section('script')
@include('franchise::partials.select2-js')
@include('franchise::contracts.partials.fee-scripts', [
    'idPrefix' => $idPrefix,
    'initialFees' => $feesPayload,
    'mode' => $mode,
])
<script>
(function () {
    const form = document.getElementById('franchise_contract_form');
    if (!form) return;

    const dropzone = document.getElementById('kt_contract_file_dropzone');
    const input = document.getElementById('contract_file');
    const instructions = document.getElementById('contract_file_upload_instructions');
    const defaultHint = @json(__('franchise::lang.contract_file_upload_hint'));

    if (dropzone && input && instructions) {
        const openPicker = function () { input.click(); };
        dropzone.addEventListener('click', openPicker);
        dropzone.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                openPicker();
            }
        });

        const setFileLabel = function (file) {
            if (file) {
                instructions.textContent = file.name;
                dropzone.classList.add('border-primary');
            } else {
                instructions.textContent = defaultHint;
                dropzone.classList.remove('border-primary');
            }
        };

        input.addEventListener('change', function () {
            const file = (input.files && input.files[0]) ? input.files[0] : null;
            setFileLabel(file);
        });

        const prevent = function (e) { e.preventDefault(); e.stopPropagation(); };
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(function (evt) {
            dropzone.addEventListener(evt, prevent, false);
        });
        dropzone.addEventListener('dragenter', function () { dropzone.classList.add('border-primary'); });
        dropzone.addEventListener('dragover', function () { dropzone.classList.add('border-primary'); });
        dropzone.addEventListener('dragleave', function () {
            if (!(input.files && input.files.length)) dropzone.classList.remove('border-primary');
        });
        dropzone.addEventListener('drop', function (e) {
            const dt = e.dataTransfer;
            if (!dt || !dt.files || !dt.files.length) return;
            const file = dt.files[0];
            const ok = /\.(pdf|jpg|jpeg|png)$/i.test(file.name);
            if (!ok) {
                instructions.textContent = @json(__('franchise::lang.contract_file_invalid_type'));
                return;
            }
            const transfer = new DataTransfer();
            transfer.items.add(file);
            input.files = transfer.files;
            setFileLabel(file);
        });
    }

    form.addEventListener('submit', function () {
        if (window.FranchiseContractFees) {
            window.FranchiseContractFees.prepareSubmit('#franchise_contract_form');
        }
        const btn = document.getElementById('franchise_contract_submit');
        if (!btn) return;
        btn.disabled = true;
        const label = btn.querySelector('.indicator-label');
        const progress = btn.querySelector('.indicator-progress');
        if (label) label.classList.add('d-none');
        if (progress) progress.classList.remove('d-none');
    });
})();
</script>
@endsection
