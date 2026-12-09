@extends('layouts.app')

@section('title', __('franchise::lang.fees_tab'))

@php
    $isRtl = app()->getLocale() === 'ar';
    $isGrantor = $isGrantor ?? true;
    $companies = $companies ?? collect();
@endphp

@section('css')
@include('franchise::partials.select2-css')
<style>
    .franchise-fees-page {
        --ff-brand: var(--bs-primary, #e9b71f);
        --ff-brand-ink: var(--bs-primary-inverse, #1e2129);
        --ff-brand-soft: var(--bs-primary-light, #fdf6e3);
        --ff-line: #ece7d8;
        --ff-ink: #1e2129;
        --ff-muted: #7e8299;
        --ff-soft: #fbf8ef;
    }
    .franchise-fees-page .ff-hero {
        border: 1px solid var(--ff-line);
        border-radius: 1.2rem;
        padding: 1.4rem 1.6rem;
        background:
            radial-gradient(900px 220px at 100% -30%, color-mix(in srgb, var(--ff-brand) 18%, transparent), transparent 58%),
            linear-gradient(160deg, #fff 0%, var(--ff-soft) 100%);
        margin-bottom: 1.25rem;
    }
    .franchise-fees-page .ff-section {
        border: 1px solid var(--ff-line);
        border-radius: 1.15rem;
        background: #fff;
        padding: 1.25rem 1.4rem;
        margin-bottom: 1.25rem;
        box-shadow: 0 8px 22px rgba(30, 33, 41, 0.035);
        position: relative;
    }
    .franchise-fees-page .ff-section::before {
        content: "";
        position: absolute;
        inset-inline-start: 0;
        top: 1rem;
        bottom: 1rem;
        width: 4px;
        border-radius: 999px;
        background: var(--ff-brand);
    }
    .franchise-fees-page .ff-section-title {
        font-size: 1.05rem;
        font-weight: 800;
        color: var(--ff-ink);
        margin-bottom: .25rem;
    }
    .franchise-fees-page .ff-section-hint {
        color: var(--ff-muted);
        font-size: .9rem;
        margin-bottom: 1rem;
    }
    .franchise-fees-page .ff-note {
        border: 1px dashed color-mix(in srgb, var(--ff-brand) 35%, #e4decb);
        background: var(--ff-brand-soft);
        border-radius: .85rem;
        padding: .75rem 1rem;
        font-size: .9rem;
        font-weight: 600;
        color: var(--ff-brand-ink);
        margin-bottom: 1rem;
    }
    .franchise-fees-page .table thead th {
        background: var(--ff-soft);
        white-space: nowrap;
    }
    .franchise-fees-page .ff-result {
        display: none;
        border-radius: .85rem;
        padding: .85rem 1rem;
        margin-top: 1rem;
        font-weight: 700;
    }
    .franchise-fees-page .ff-result.is-ok {
        display: block;
        background: #e8fff3;
        color: #0d6b3c;
        border: 1px solid #b7f0d2;
    }
    .franchise-fees-page .ff-result.is-err {
        display: block;
        background: #fff5f5;
        color: #a10f2b;
        border: 1px solid #f3c2cb;
    }
    .franchise-fees-page .badge-ff-calculated { background: #fff4d6; color: #8a6a10; }
    .franchise-fees-page .badge-ff-pending_review { background: #fff0db; color: #b36b00; }
    .franchise-fees-page .badge-ff-approved { background: #e8fff3; color: #0d6b3c; }
    .franchise-fees-page .badge-ff-invoiced { background: #eef6ff; color: #1b84ff; }
    .franchise-fees-page .badge-ff-paid { background: #e8fff3; color: #0d6b3c; }
    .franchise-fees-page .badge-ff-cancelled { background: #f5f5f8; color: #7e8299; }
    #ff_drill_modal .modal-body { overflow-x: hidden; }
    #ff_drill_modal .ff-drill-summary {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: .85rem;
        margin-bottom: 1.25rem;
    }
    #ff_drill_modal .ff-drill-kpi {
        border: 1px solid var(--ff-line, #ece7d8);
        border-radius: .9rem;
        background: linear-gradient(180deg, #fff 0%, var(--ff-soft, #fbf8ef) 140%);
        padding: .9rem 1rem;
        min-width: 0;
    }
    #ff_drill_modal .ff-drill-kpi .k {
        color: var(--ff-muted, #7e8299);
        font-size: .78rem;
        font-weight: 700;
        margin-bottom: .35rem;
    }
    #ff_drill_modal .ff-drill-kpi .v {
        color: var(--ff-ink, #1e2129);
        font-size: 1rem;
        font-weight: 800;
        word-break: break-word;
    }
    #ff_drill_modal .ff-drill-block {
        border: 1px solid var(--ff-line, #ece7d8);
        border-radius: 1rem;
        padding: 1rem 1.15rem;
        margin-bottom: 1rem;
        background: #fff;
    }
    #ff_drill_modal .ff-drill-block h4 {
        font-size: 1rem;
        font-weight: 800;
        margin-bottom: .85rem;
    }
    #ff_drill_modal .ff-kv {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .65rem 1.25rem;
    }
    #ff_drill_modal .ff-kv-item {
        display: flex;
        flex-direction: column;
        gap: .2rem;
        min-width: 0;
    }
    #ff_drill_modal .ff-kv-item .k {
        color: #7e8299;
        font-size: .8rem;
        font-weight: 600;
    }
    #ff_drill_modal .ff-kv-item .v {
        color: #1e2129;
        font-weight: 700;
        word-break: break-word;
    }
    #ff_drill_modal .ff-empty {
        color: #a1a5b7;
        font-weight: 600;
        padding: .75rem 0;
    }
    #ff_drill_modal .table { margin-bottom: 0; }
    @media (max-width: 991.98px) {
        #ff_drill_modal .ff-drill-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        #ff_drill_modal .ff-kv { grid-template-columns: 1fr; }
    }
    @media (max-width: 767.98px) {
        .franchise-fees-page .ff-section::before { display: none; }
        #ff_drill_modal .ff-drill-summary { grid-template-columns: 1fr; }
    }
</style>
@endsection

@section('content')
<div class="container-fluid py-3 franchise-fees-page franchise-select2-scope" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    <div class="ff-hero">
        <h1 class="fs-2x fw-bolder text-gray-900 mb-2">{{ __('franchise::lang.fees_tab') }}</h1>
        <p class="text-muted mb-0">{{ __('franchise::lang.fees_tab_hint') }}</p>
    </div>

    <div class="ff-note">{{ __('franchise::lang.fees_isolation_note') }}</div>

    {{-- Filters --}}
    <div class="ff-section">
        <div class="row g-4 align-items-end">
            @if ($isGrantor)
            <div class="col-md-4">
                <label class="fs-7 fw-semibold mb-2">{{ __('franchise::lang.fees_filter_company') }}</label>
                <select id="ff_filter_company" class="form-select form-select-sm js-franchise-select2">
                    <option value="">{{ __('franchise::lang.fees_filter_all_companies') }}</option>
                    @foreach ($companies as $c)
                        <option value="{{ $c->id }}">{{ $isRtl ? $c->name_ar : ($c->name_en ?: $c->name_ar) }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div class="{{ $isGrantor ? 'col-md-3' : 'col-md-5' }}">
                <label class="fs-7 fw-semibold mb-2">{{ __('franchise::lang.fee_type') }}</label>
                <select id="ff_filter_type" class="form-select form-select-sm js-franchise-select2">
                    <option value="">{{ __('franchise::lang.fees_filter_all_types') }}</option>
                    <option value="royalty">{{ __('franchise::lang.fee_type_royalty') }}</option>
                    <option value="marketing">{{ __('franchise::lang.fee_type_marketing') }}</option>
                </select>
            </div>
            <div class="{{ $isGrantor ? 'col-md-3' : 'col-md-5' }}">
                <label class="fs-7 fw-semibold mb-2">{{ __('franchise::lang.fee_status') }}</label>
                <select id="ff_filter_status" class="form-select form-select-sm js-franchise-select2">
                    <option value="">{{ __('franchise::lang.fees_filter_all_statuses') }}</option>
                    <option value="calculated">{{ __('franchise::lang.fees_status_calculated') }}</option>
                    <option value="pending_review">{{ __('franchise::lang.fees_status_pending_review') }}</option>
                    <option value="approved">{{ __('franchise::lang.fees_status_approved') }}</option>
                    <option value="invoiced">{{ __('franchise::lang.fees_status_invoiced') }}</option>
                    <option value="paid">{{ __('franchise::lang.fees_status_paid') }}</option>
                    <option value="cancelled">{{ __('franchise::lang.fees_status_cancelled') }}</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="button" class="btn btn-light w-100" id="ff_refresh_btn">{{ __('franchise::lang.fees_refresh') }}</button>
            </div>
        </div>
    </div>

    {{-- Rules (read-only, contract-linked only) --}}
    <div class="ff-section">
        <div class="mb-3">
            <div class="ff-section-title">{{ __('franchise::lang.fees_rules_section') }}</div>
            <div class="ff-section-hint mb-2">{{ __('franchise::lang.fees_rules_section_hint') }}</div>
            <div class="text-muted fs-8">{{ __('franchise::lang.fees_rules_readonly_hint') }}</div>
        </div>
        <div class="table-responsive">
            <table class="table table-row-bordered align-middle gs-3 mb-0">
                <thead>
                    <tr>
                        @if ($isGrantor)<th>{{ __('franchise::lang.fees_company') }}</th>@endif
                        <th>{{ __('franchise::lang.fees_contract_id') }}</th>
                        <th>{{ __('franchise::lang.fee_type') }}</th>
                        <th>{{ __('franchise::lang.contract_fee_calc_method') }}</th>
                        <th>{{ __('franchise::lang.contract_fee_scope') }}</th>
                        <th>{{ __('franchise::lang.fees_effective_from') }}</th>
                        <th>{{ __('franchise::lang.fees_effective_to') }}</th>
                        <th>{{ __('franchise::lang.fee_status') }}</th>
                        @if ($isGrantor)<th></th>@endif
                    </tr>
                </thead>
                <tbody id="ff_rules_body">
                    <tr><td colspan="{{ $isGrantor ? 9 : 7 }}" class="text-muted">{{ __('franchise::lang.fees_loading') }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Calculate --}}
    @if ($isGrantor)
    <div class="ff-section">
        <div class="ff-section-title">{{ __('franchise::lang.fees_calculate_section') }}</div>
        <div class="ff-section-hint">{{ __('franchise::lang.fees_calculate_section_hint') }}</div>
        <form id="ff_calculate_form" class="row g-4">
            <div class="col-md-4">
                <label class="required fs-7 fw-semibold mb-2">{{ __('franchise::lang.fees_filter_company') }}</label>
                <select name="franchise_company_id" id="ff_calc_company" class="form-select form-select-sm js-franchise-select2" required>
                    <option value="">—</option>
                    @foreach ($companies as $c)
                        <option value="{{ $c->id }}">{{ $isRtl ? $c->name_ar : ($c->name_en ?: $c->name_ar) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="required fs-7 fw-semibold mb-2">{{ __('franchise::lang.fee_type') }}</label>
                <select name="fee_type" id="ff_calc_type" class="form-select form-select-sm js-franchise-select2" required>
                    <option value="royalty">{{ __('franchise::lang.fee_type_royalty') }}</option>
                    <option value="marketing">{{ __('franchise::lang.fee_type_marketing') }}</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="required fs-7 fw-semibold mb-2">{{ __('franchise::lang.start_date') }}</label>
                <input type="date" name="period_start" id="ff_calc_start" class="form-control form-control-solid" required>
            </div>
            <div class="col-md-2">
                <label class="required fs-7 fw-semibold mb-2">{{ __('franchise::lang.end_date') }}</label>
                <input type="date" name="period_end" id="ff_calc_end" class="form-control form-control-solid" required>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100" id="ff_calc_btn">
                    <span class="indicator-label">{{ __('franchise::lang.fees_run_calculate') }}</span>
                    <span class="indicator-progress d-none">{{ __('franchise::lang.fees_calculating') }}</span>
                </button>
            </div>
        </form>
        <div id="ff_calc_result" class="ff-result" role="status"></div>
    </div>
    @endif

    {{-- Accruals --}}
    <div class="ff-section">
        <div class="ff-section-title">{{ __('franchise::lang.fees_accruals_section') }}</div>
        <div class="ff-section-hint">{{ __('franchise::lang.fees_accruals_section_hint') }}</div>
        <div class="table-responsive">
            <table class="table table-row-bordered align-middle gs-3 mb-0">
                <thead>
                    <tr>
                        <th>{{ __('franchise::lang.fee_reference') }}</th>
                        <th>{{ __('franchise::lang.fee_type') }}</th>
                        <th>{{ __('franchise::lang.fee_period') }}</th>
                        @if ($isGrantor)<th>{{ __('franchise::lang.fees_company') }}</th>@endif
                        <th>{{ __('franchise::lang.fees_branch') }}</th>
                        <th>{{ __('franchise::lang.fee_basis') }}</th>
                        <th>{{ __('franchise::lang.fees_fee_amount') }}</th>
                        <th>{{ __('franchise::lang.fees_adjustment_total') }}</th>
                        <th>{{ __('franchise::lang.fees_net_amount') }}</th>
                        <th>{{ __('franchise::lang.fee_status') }}</th>
                        <th>{{ __('franchise::lang.fees_actions') }}</th>
                    </tr>
                </thead>
                <tbody id="ff_accruals_body">
                    <tr><td colspan="{{ $isGrantor ? 11 : 10 }}" class="text-muted">{{ __('franchise::lang.fees_loading') }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Adjust modal --}}
<div class="modal fade" id="ff_adjust_modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mw-550px">
        <div class="modal-content">
            <form id="ff_adjust_form">
                <input type="hidden" id="ff_adjust_accrual_id">
                <div class="modal-header">
                    <h2 class="fw-bold">{{ __('franchise::lang.fees_adjust_title') }}</h2>
                    <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal">
                        <i class="ki-outline ki-cross fs-1"></i>
                    </div>
                </div>
                <div class="modal-body py-8 px-lg-12">
                    <div class="text-muted fs-7 mb-5">{{ __('franchise::lang.fees_adjust_hint') }}</div>
                    <div class="mb-5">
                        <label class="required fs-7 fw-semibold mb-2">{{ __('franchise::lang.fees_adjust_type') }}</label>
                        <select id="ff_adjust_type" class="form-select form-select-sm js-franchise-select2" required>
                            <option value="credit_note">{{ __('franchise::lang.fees_adjust_credit') }}</option>
                            <option value="debit_note">{{ __('franchise::lang.fees_adjust_debit') }}</option>
                            <option value="adjustment">{{ __('franchise::lang.fees_adjust_generic') }}</option>
                        </select>
                    </div>
                    <div class="mb-5">
                        <label class="required fs-7 fw-semibold mb-2">{{ __('franchise::lang.fees_adjust_amount') }}</label>
                        <input type="number" step="0.01" id="ff_adjust_amount" class="form-control form-control-solid" required>
                    </div>
                    <div class="mb-2">
                        <label class="required fs-7 fw-semibold mb-2">{{ __('franchise::lang.fees_adjust_reason') }}</label>
                        <textarea id="ff_adjust_reason" class="form-control form-control-solid" rows="3" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('franchise::lang.cancel') }}</button>
                    <button type="submit" class="btn btn-primary">{{ __('franchise::lang.fees_save_adjustment') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Drill-down modal --}}
<div class="modal fade" id="ff_drill_modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable mw-1000px">
        <div class="modal-content" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
            <div class="modal-header">
                <h2 class="fw-bold mb-0">{{ __('franchise::lang.fees_drilldown_title') }}</h2>
                <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal">
                    <i class="ki-outline ki-cross fs-1"></i>
                </div>
            </div>
            <div class="modal-body py-8 px-lg-10">
                <div id="ff_drill_summary" class="ff-drill-summary"></div>

                <div class="ff-drill-block">
                    <h4>{{ __('franchise::lang.fees_rule_used') }}</h4>
                    <div id="ff_drill_rule" class="ff-kv"></div>
                </div>

                <div class="ff-drill-block">
                    <h4>{{ __('franchise::lang.fees_included_sales') }} <span class="text-muted fs-7 fw-semibold" id="ff_drill_included_count"></span></h4>
                    <div class="table-responsive">
                        <table class="table table-row-bordered align-middle gs-3">
                            <thead>
                                <tr>
                                    <th>{{ __('franchise::lang.fees_txn_ref') }}</th>
                                    <th>{{ __('franchise::lang.fees_txn_date') }}</th>
                                    <th>{{ __('franchise::lang.fees_txn_type') }}</th>
                                    <th>{{ __('franchise::lang.fees_txn_before_tax') }}</th>
                                    <th>{{ __('franchise::lang.fees_txn_contribution') }}</th>
                                </tr>
                            </thead>
                            <tbody id="ff_drill_included"></tbody>
                        </table>
                    </div>
                </div>

                <div class="ff-drill-block mb-0">
                    <h4>{{ __('franchise::lang.fees_excluded_sales') }} <span class="text-muted fs-7 fw-semibold" id="ff_drill_excluded_count"></span></h4>
                    <div class="table-responsive">
                        <table class="table table-row-bordered align-middle gs-3">
                            <thead>
                                <tr>
                                    <th>{{ __('franchise::lang.fees_txn_ref') }}</th>
                                    <th>{{ __('franchise::lang.fees_txn_date') }}</th>
                                    <th>{{ __('franchise::lang.fees_txn_type') }}</th>
                                    <th>{{ __('franchise::lang.fees_txn_before_tax') }}</th>
                                    <th>{{ __('franchise::lang.fees_exclusion_reason') }}</th>
                                </tr>
                            </thead>
                            <tbody id="ff_drill_excluded"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('franchise::lang.cancel') }}</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
@include('franchise::partials.select2-js')
@include('franchise::fees.partials.scripts')
@endsection
