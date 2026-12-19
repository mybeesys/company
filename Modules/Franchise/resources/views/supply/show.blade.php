@extends('layouts.app')

@section('title', $order->reference_no ?: __('franchise::lang.supply_view_details'))

@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
    $boot = $supplyBoot ?? [];
    $company = $order->company;
    $establishment = $order->establishment;
    $companyName = $company
        ? ($isRtl ? ($company->name_ar ?: $company->name_en) : ($company->name_en ?: $company->name_ar))
        : '—';
    $establishmentName = $establishment
        ? ($isRtl ? ($establishment->name ?: $establishment->name_en) : ($establishment->name_en ?: $establishment->name))
        : (string) ($order->establishment_id ?: '—');

    $grantor = $parties['grantor'] ?? null;
    $franchisee = $parties['franchisee'] ?? null;
    $grantorName = $grantor
        ? ($grantor['contact_name'] ?? ($isRtl ? ($grantor['label_ar'] ?? null) : ($grantor['label_en'] ?? null)) ?? '—')
        : '—';
    $franchiseeName = $franchisee
        ? ($franchisee['contact_name']
            ?? ($isRtl
                ? ($franchisee['company_name_ar'] ?? $franchisee['label_ar'] ?? null)
                : ($franchisee['company_name_en'] ?? $franchisee['label_en'] ?? null))
            ?? '—')
        : '—';
    $supplierContactId = $grantor['contact_id'] ?? $order->supplier_contact_id ?? '—';
    $customerContactId = $franchisee['contact_id'] ?? $order->customer_contact_id ?? '—';

    $billing = $billing ?? [];
    $settlement = $billing['settlement'] ?? [];
    $sellId = data_get($billing, 'sell_document.id') ?: $order->billing_document_id;
    $purchaseId = data_get($billing, 'purchase_document.id') ?: $order->billing_purchase_document_id;
    $sellLabel = $sellId
        ? __('franchise::lang.supply_billing_document_id', ['id' => $sellId])
        : __('franchise::lang.supply_billing_not_linked');
    $purchaseLabel = $purchaseId
        ? __('franchise::lang.supply_billing_document_id', ['id' => $purchaseId])
        : __('franchise::lang.supply_billing_not_linked');

    $billingStatus = $order->billing_status;
    $billingStatusLabel = match ($billingStatus) {
        null, '', 'none' => __('franchise::lang.supply_billing_none'),
        'draft_pending' => __('franchise::lang.supply_billing_draft_pending'),
        'posted' => __('franchise::lang.supply_billing_posted'),
        default => $billingStatus,
    };

    $fin = $financial ?? [];
    $finLines = collect($fin['lines'] ?? [])->keyBy(fn ($l) => (string) ($l['line_id'] ?? ''));
    $statusKey = 'franchise::lang.supply_status_'.$order->status;
    $statusLabel = __($statusKey);
    if ($statusLabel === $statusKey) {
        $statusLabel = $order->status;
    }

    $actionLabels = [
        'submit' => __('franchise::lang.supply_submit'),
        'approve' => __('franchise::lang.supply_approve'),
        'prepare' => __('franchise::lang.supply_prepare'),
        'ship' => __('franchise::lang.supply_ship'),
        'receive' => __('franchise::lang.supply_receive'),
        'close' => __('franchise::lang.supply_close'),
        'cancel' => __('franchise::lang.supply_cancel'),
    ];

    $statusBadgeClass = function (?string $status): string {
        return match ((string) $status) {
            'draft' => 'fs-status-badge st-draft',
            'submitted' => 'fs-status-badge st-submitted',
            'approved' => 'fs-status-badge st-approved',
            'partially_approved' => 'fs-status-badge st-partially_approved',
            'preparing' => 'fs-status-badge st-preparing',
            'shipped' => 'fs-status-badge st-shipped',
            'partially_received' => 'fs-status-badge st-partially_received',
            'received' => 'fs-status-badge st-received',
            'closed' => 'fs-status-badge st-closed',
            'cancelled' => 'fs-status-badge st-cancelled',
            default => 'fs-status-badge st-draft',
        };
    };

    $money = fn ($v) => number_format((float) ($v ?? 0), 2);
@endphp

@section('css')
<style>
    .franchise-supply-show {
        --fs-brand: var(--bs-primary, #e9b71f);
        --fs-brand-ink: var(--bs-primary-inverse, #1e2129);
        --fs-brand-soft: var(--bs-primary-light, #fdf6e3);
        --fs-line: #ece7d8;
        --fs-ink: #1e2129;
        --fs-muted: #7e8299;
        --fs-soft: #fbf8ef;
        max-width: 100%;
        overflow-x: hidden;
    }
    .tooltip-inner { max-width: 22rem; text-align: start; }
    .franchise-supply-show .fs-doc {
        border: 1px solid var(--fs-line);
        border-radius: 1.25rem;
        background: #fff;
        box-shadow: 0 14px 34px rgba(30, 33, 41, 0.05);
        overflow: hidden;
        margin-bottom: 1.25rem;
    }
    .franchise-supply-show .fs-doc-head {
        padding: 1.55rem 1.75rem 1.35rem;
        background:
            radial-gradient(900px 220px at 100% -30%, color-mix(in srgb, var(--fs-brand) 20%, transparent), transparent 58%),
            linear-gradient(160deg, #fff 0%, var(--fs-soft) 100%);
        border-bottom: 1px solid var(--fs-line);
    }
    .franchise-supply-show .fs-doc-body { padding: 1.5rem 1.75rem 1.75rem; }
    .franchise-supply-show .fs-kicker {
        color: var(--fs-muted);
        font-size: .8rem;
        font-weight: 700;
        letter-spacing: .03em;
        text-transform: uppercase;
        margin-bottom: .35rem;
    }
    .franchise-supply-show .fs-ref {
        font-size: 1.85rem;
        font-weight: 800;
        color: var(--fs-ink);
        line-height: 1.2;
        word-break: break-word;
    }
    .franchise-supply-show .fs-meta-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 1rem;
        margin-top: 1.25rem;
    }
    .franchise-supply-show .fs-meta-item .k {
        color: var(--fs-muted);
        font-size: .8rem;
        font-weight: 600;
        margin-bottom: .25rem;
    }
    .franchise-supply-show .fs-meta-item .v {
        color: var(--fs-ink);
        font-weight: 700;
        word-break: break-word;
    }
    .franchise-supply-show .fs-parties {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1rem;
        margin-bottom: 1.25rem;
    }
    .franchise-supply-show .fs-party {
        border: 1px solid var(--fs-line);
        border-radius: 1.1rem;
        padding: 1.15rem 1.25rem;
        background: linear-gradient(165deg, #fff 0%, var(--fs-soft) 160%);
        position: relative;
    }
    .franchise-supply-show .fs-party::before {
        content: "";
        position: absolute;
        inset-inline-start: 0;
        top: .9rem;
        bottom: .9rem;
        width: 4px;
        border-radius: 999px;
        background: var(--fs-brand);
    }
    .franchise-supply-show .fs-party .role {
        color: var(--fs-muted);
        font-size: .8rem;
        font-weight: 700;
        margin-bottom: .35rem;
    }
    .franchise-supply-show .fs-party .name {
        font-size: 1.05rem;
        font-weight: 800;
        color: var(--fs-ink);
        margin-bottom: .35rem;
    }
    .franchise-supply-show .fs-party .sub {
        color: var(--fs-muted);
        font-size: .86rem;
        font-weight: 600;
    }
    .franchise-supply-show .fs-section-title {
        display: flex;
        align-items: center;
        gap: .55rem;
        font-size: 1.05rem;
        font-weight: 800;
        color: var(--fs-ink);
        margin: 0 0 1rem;
    }
    .franchise-supply-show .fs-section-title::before {
        content: "";
        width: .5rem;
        height: 1.05rem;
        border-radius: 999px;
        background: var(--fs-brand);
        flex-shrink: 0;
    }
    .franchise-supply-show .fs-billing {
        border: 1px dashed color-mix(in srgb, var(--fs-brand) 40%, #e4decb);
        border-radius: 1rem;
        background: var(--fs-brand-soft);
        padding: 1rem 1.15rem;
        margin-bottom: 1.25rem;
    }
    .franchise-supply-show .table thead th {
        background: var(--fs-soft);
        border-bottom-color: var(--fs-line) !important;
        color: var(--fs-muted);
        font-weight: 700;
        white-space: nowrap;
    }
    .franchise-supply-show .fs-totals {
        margin-top: 1rem;
        display: flex;
        justify-content: flex-end;
    }
    .franchise-supply-show .fs-totals-box {
        min-width: min(100%, 320px);
        border: 1px solid var(--fs-line);
        border-radius: 1rem;
        padding: .85rem 1.1rem;
        background: linear-gradient(180deg, #fff 0%, var(--fs-soft) 140%);
    }
    .franchise-supply-show .fs-totals-box .row-line {
        display: flex;
        justify-content: space-between;
        gap: 1rem;
        padding: .35rem 0;
        font-weight: 600;
        color: var(--fs-muted);
    }
    .franchise-supply-show .fs-totals-box .row-line strong {
        color: var(--fs-ink);
        font-weight: 800;
    }
    .franchise-supply-show .fs-totals-box .row-line.is-total {
        border-top: 1px solid var(--fs-line);
        margin-top: .35rem;
        padding-top: .65rem;
        color: var(--fs-ink);
        font-size: 1.05rem;
    }
    .franchise-supply-show .fs-history-table tbody tr:first-child td {
        background: color-mix(in srgb, var(--fs-brand-soft) 45%, #fff);
    }
    .franchise-supply-show .fs-status-badge {
        display: inline-flex;
        align-items: center;
        border-radius: .65rem;
        padding: .4rem .7rem;
        font-size: .82rem;
        font-weight: 700;
        white-space: nowrap;
        border: 1px solid transparent;
    }
    .franchise-supply-show .fs-status-badge.st-draft {
        background: #f5f5f8; color: #7e8299; border-color: #e1e3ea;
    }
    .franchise-supply-show .fs-status-badge.st-submitted {
        background: #eef6ff; color: #3e97ff; border-color: #cce3ff;
    }
    .franchise-supply-show .fs-status-badge.st-approved,
    .franchise-supply-show .fs-status-badge.st-received {
        background: #e8fff3; color: #0d6b3c; border-color: #b7f0d4;
    }
    .franchise-supply-show .fs-status-badge.st-partially_approved,
    .franchise-supply-show .fs-status-badge.st-partially_received {
        background: #fff8dd; color: #b38600; border-color: #ffe8a3;
    }
    .franchise-supply-show .fs-status-badge.st-preparing {
        background: #f8f5ff; color: #7239ea; border-color: #ddcffc;
    }
    .franchise-supply-show .fs-status-badge.st-shipped {
        background: #fff4de; color: #c47d00; border-color: #ffd999;
    }
    .franchise-supply-show .fs-status-badge.st-closed {
        background: #1e2129; color: #fff; border-color: #1e2129;
    }
    .franchise-supply-show .fs-status-badge.st-cancelled {
        background: #fff5f8; color: #f1416c; border-color: #ffc5d3;
    }
    .franchise-supply-show .fs-actions-bar {
        display: flex;
        flex-wrap: wrap;
        gap: .65rem;
        justify-content: flex-end;
        padding: 1rem 0 2rem;
    }
    .franchise-supply-show .fs-action-panel {
        border: 1px solid var(--fs-line);
        border-radius: 1.15rem;
        background: #fff;
        padding: 1.25rem 1.4rem;
        margin-bottom: 1rem;
        box-shadow: 0 10px 24px rgba(30, 33, 41, 0.04);
        max-width: 100%;
        overflow-x: hidden;
    }
    .franchise-supply-show .fs-action-panel .nav-line-tabs .nav-link {
        min-width: 9rem;
        color: #3f4254;
        font-weight: 700;
    }
    .franchise-supply-show .fs-action-panel .nav-line-tabs .nav-link.active {
        color: #181c32;
    }
    .franchise-supply-show .fs-approve-row {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        gap: 1rem 1.25rem;
        align-items: center;
        width: 100%;
        max-width: 100%;
    }
    .franchise-supply-show .fs-approve-row:has(#action-grantor-cash-wrap.d-none) {
        grid-template-columns: minmax(0, 1fr);
    }
    .franchise-supply-show .fs-approve-field {
        display: flex;
        align-items: center;
        min-width: 0;
        max-width: 100%;
    }
    .franchise-supply-show .fs-approve-field > label {
        width: 7.25rem;
        flex: 0 0 7.25rem;
        margin: 0;
        margin-inline-end: .65rem;
        color: #181c32;
    }
    .franchise-supply-show .fs-approve-field.is-account > label {
        width: 5.5rem;
        flex-basis: 5.5rem;
    }
    .franchise-supply-show .fs-approve-field > .form-select {
        flex: 1 1 auto;
        width: auto !important;
        min-width: 0;
        padding: 7px;
        min-height: 40px;
    }
    .franchise-supply-show .fs-approve-field .select2-container {
        flex: 1 1 auto;
        width: auto !important;
        min-width: 0;
        max-width: 100%;
    }
    .franchise-supply-show .fs-approve-field .select2-container .select2-selection {
        min-height: 40px;
        border: 1px solid var(--bs-gray-300);
        display: flex;
        align-items: center;
    }
    .franchise-supply-show .fs-zatca-notice {
        border: 1px dashed #c4c9d4 !important;
        background: #f4f6f9;
        color: #181c32;
        line-height: 1.75;
    }
    .franchise-supply-show .fs-zatca-notice .fs-zatca-text {
        color: #181c32;
        font-size: 1rem;
        font-weight: 700;
    }
    .franchise-supply-show .fs-zatca-notice .fs-zatca-text .fs-zatca-final {
        color: #3f4254;
        font-weight: 700;
    }
    .franchise-supply-show .fs-action-panel .dropzone {
        min-height: auto;
        cursor: pointer;
        border: 1px dashed #e4e6ef !important;
        background-color: #f9f9fb !important;
        border-radius: .75rem !important;
    }
    .franchise-supply-show .fs-action-panel .dropzone .dz-message {
        margin: 0 !important;
        display: flex;
        align-items: center;
        justify-content: flex-start;
        text-align: start;
    }
    @media (max-width: 991.98px) {
        .franchise-supply-show .fs-approve-row,
        .franchise-supply-show .fs-approve-row:has(#action-grantor-cash-wrap.d-none) {
            grid-template-columns: minmax(0, 1fr);
        }
    }
    @media (max-width: 991.98px) {
        .franchise-supply-show .fs-meta-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .franchise-supply-show .fs-parties { grid-template-columns: 1fr; }
    }
    @media (max-width: 575.98px) {
        .franchise-supply-show .fs-meta-grid { grid-template-columns: 1fr; }
        .franchise-supply-show .fs-doc-head,
        .franchise-supply-show .fs-doc-body { padding: 1.15rem; }
    }
    @media print {
        .fs-actions-bar, .fs-action-panel, .btn { display: none !important; }
        .franchise-supply-show .fs-doc { box-shadow: none; }
    }
</style>
@endsection

@section('content')
<div class="container-fluid py-3 franchise-supply-show" id="franchise-supply-show" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <a href="{{ route('franchise.supply.index') }}" class="btn btn-light">
            <i class="ki-outline ki-arrow-{{ $isRtl ? 'left' : 'right' }} fs-3 me-1"></i>
            {{ __('franchise::lang.back') }}
        </a>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-light" onclick="window.print()">
                <i class="ki-outline ki-printer fs-3 me-1"></i>
                {{ __('franchise::lang.print') }}
            </button>
        </div>
    </div>

    <div class="fs-doc">
        <div class="fs-doc-head">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <div class="fs-kicker">{{ __('franchise::lang.supply_order_document') }}</div>
                    <div class="fs-ref">{{ $order->reference_no ?: ('#'.$order->id) }}</div>
                </div>
                <div class="text-end">
                    <span class="{{ $statusBadgeClass($order->status) }} fs-6">
                        {{ __('franchise::lang.supply_status_'.$order->status) }}
                    </span>
                    <div class="text-muted fs-8 fw-semibold mt-2">
                        {{ optional($order->created_at)->format('Y-m-d H:i') }}
                    </div>
                </div>
            </div>

            <div class="fs-meta-grid">
                <div class="fs-meta-item">
                    <div class="k">{{ __('franchise::lang.supply_company') }}</div>
                    <div class="v">{{ $companyName }}</div>
                </div>
                <div class="fs-meta-item">
                    <div class="k">{{ __('franchise::lang.supply_establishment') }}</div>
                    <div class="v">{{ $establishmentName }}</div>
                </div>
                <div class="fs-meta-item">
                    <div class="k">{{ __('franchise::lang.supply_billing_status') }}</div>
                    <div class="v">{{ $billingStatusLabel }}</div>
                </div>
                <div class="fs-meta-item">
                    <div class="k">{{ __('franchise::lang.notes') }}</div>
                    <div class="v">{{ $order->notes ?: '—' }}</div>
                </div>
            </div>
        </div>

        <div class="fs-doc-body">
            <div class="fs-parties">
                <div class="fs-party">
                    <div class="role">{{ __('franchise::lang.supply_parties_grantor') }}</div>
                    <div class="name">{{ $grantorName }}</div>
                    <div class="sub">{{ __('franchise::lang.supply_parties_supplier_contact') }}: {{ $supplierContactId }}</div>
                </div>
                <div class="fs-party">
                    <div class="role">{{ __('franchise::lang.supply_parties_franchisee') }}</div>
                    <div class="name">{{ $franchiseeName }}</div>
                    <div class="sub">{{ __('franchise::lang.supply_parties_customer_contact') }}: {{ $customerContactId }}</div>
                </div>
            </div>

            <div class="fs-billing">
                <div class="fw-bold text-gray-900 mb-2 d-inline-flex align-items-center">
                    {{ __('franchise::lang.supply_billing_status') }}: {{ $billingStatusLabel }}
                    <x-form.field-hint :hint="__('franchise::lang.supply_billing_credit_notice')" />
                </div>
                <div class="text-muted fs-7 fw-semibold">{{ __('franchise::lang.supply_billing_sell_draft') }}: {{ $sellLabel }}</div>
                <div class="text-muted fs-7 fw-semibold">{{ __('franchise::lang.supply_billing_purchase_draft') }}: {{ $purchaseLabel }}</div>
            </div>

            @if (! empty($settlement['posted']))
                @php
                    $isFranchiseeViewer = (bool) ($boot['is_franchisee'] ?? false);
                    $remaining = $isFranchiseeViewer
                        ? (float) ($settlement['purchase_remaining'] ?? 0)
                        : (float) ($settlement['sell_remaining'] ?? 0);
                @endphp
                <div class="fs-billing" id="supply-settlement-panel">
                    <div class="fw-bold text-gray-900 mb-2">{{ __('franchise::lang.supply_settlement_title') }}</div>
                    <div class="text-muted fs-7 fw-semibold mb-3">{{ __('franchise::lang.supply_settlement_hint') }}</div>
                    @if ($remaining > 0.009)
                        <div class="fw-semibold mb-3">
                            {{ __('franchise::lang.supply_settlement_remaining') }}: {{ $money($remaining) }}
                        </div>
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            @if (! $isFranchiseeViewer && ! empty($settlement['can_customer_receipt']) && ! empty($settlement['customer_receipt_url']))
                                <a class="btn btn-sm btn-primary" href="{{ $settlement['customer_receipt_url'] }}">
                                    {{ __('franchise::lang.supply_collect_customer_receipt') }}
                                </a>
                            @endif
                            @if ($isFranchiseeViewer && ! empty($settlement['can_supplier_receipt']) && ! empty($settlement['supplier_receipt_url']))
                                <a class="btn btn-sm btn-primary" href="{{ $settlement['supplier_receipt_url'] }}">
                                    {{ __('franchise::lang.supply_pay_supplier_voucher') }}
                                </a>
                            @endif
                            @if (! $isFranchiseeViewer && ! empty($settlement['can_receipt_voucher']) && ! empty($settlement['receipt_voucher_url']))
                                <a class="btn btn-sm btn-light-primary" href="{{ $settlement['receipt_voucher_url'] }}">
                                    {{ __('franchise::lang.supply_collect_receipt_voucher') }}
                                </a>
                            @endif
                            @if ($isFranchiseeViewer && ! empty($settlement['can_payment_voucher']) && ! empty($settlement['payment_voucher_url']))
                                <a class="btn btn-sm btn-light-primary" href="{{ $settlement['payment_voucher_url'] }}">
                                    {{ __('franchise::lang.supply_pay_payment_voucher') }}
                                </a>
                            @endif
                        </div>
                        <div class="text-muted fs-8 fw-semibold mb-2">{{ __('franchise::lang.supply_settlement_invoice_hint') }}</div>
                        <div class="text-muted fs-8 fw-semibold mb-3">{{ __('franchise::lang.supply_settlement_voucher_hint') }}</div>
                    @else
                        <div class="fw-semibold text-success mb-3">{{ __('franchise::lang.supply_settlement_settled') }}</div>
                    @endif
                    <div class="d-flex flex-wrap gap-2">
                        @if (! $isFranchiseeViewer && ! empty($settlement['can_customer_receipts_index']) && ! empty($settlement['customer_receipts_index_url']))
                            <a class="btn btn-sm btn-light" href="{{ $settlement['customer_receipts_index_url'] }}">
                                {{ __('franchise::lang.supply_open_customer_receipts') }}
                            </a>
                        @endif
                        @if ($isFranchiseeViewer && ! empty($settlement['can_supplier_receipts_index']) && ! empty($settlement['supplier_receipts_index_url']))
                            <a class="btn btn-sm btn-light" href="{{ $settlement['supplier_receipts_index_url'] }}">
                                {{ __('franchise::lang.supply_open_supplier_vouchers') }}
                            </a>
                        @endif
                        @if (! $isFranchiseeViewer && ! empty($settlement['can_receipt_vouchers_index']) && ! empty($settlement['receipt_vouchers_index_url']))
                            <a class="btn btn-sm btn-light" href="{{ $settlement['receipt_vouchers_index_url'] }}">
                                {{ __('franchise::lang.supply_open_receipt_vouchers') }}
                            </a>
                        @endif
                        @if ($isFranchiseeViewer && ! empty($settlement['can_payment_vouchers_index']) && ! empty($settlement['payment_vouchers_index_url']))
                            <a class="btn btn-sm btn-light" href="{{ $settlement['payment_vouchers_index_url'] }}">
                                {{ __('franchise::lang.supply_open_payment_vouchers') }}
                            </a>
                        @endif
                    </div>
                    <div class="text-muted fs-8 fw-semibold mt-3">{{ __('franchise::lang.supply_settlement_manual_hint') }}</div>
                </div>
            @endif

            @if (! empty($discrepancy['has_discrepancy']))
                <div class="alert alert-warning">{{ __('franchise::lang.supply_receive_short_warning') }}</div>
            @endif

            <h3 class="fs-section-title">{{ __('franchise::lang.supply_lines') }}</h3>
            <div class="table-responsive mb-2">
                <table class="table table-row-bordered align-middle gs-3 gy-3">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('franchise::lang.supply_product') }}</th>
                            <th>{{ __('franchise::lang.supply_unit') }}</th>
                            <th>{{ __('franchise::lang.supply_requested_qty') }}</th>
                            <th>{{ __('franchise::lang.supply_approved_qty') }}</th>
                            <th>{{ __('franchise::lang.supply_shipped_qty') }}</th>
                            <th>{{ __('franchise::lang.supply_received_qty') }}</th>
                            <th>{{ __('franchise::lang.supply_unit_price') }}</th>
                            <th>{{ __('franchise::lang.supply_line_total') }}</th>
                            <th>{{ __('franchise::lang.supply_discrepancy_qty') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($order->lines as $i => $line)
                            @php
                                $fl = $finLines->get((string) $line->id, []);
                                $unitPrice = $fl['unit_price'] ?? $line->unit_cost ?? 0;
                                $lineTotal = $fl['line_total'] ?? ((float) $unitPrice * (float) ($fl['qty'] ?? $line->requested_qty ?? 0));
                            @endphp
                            <tr>
                                <td class="text-muted">{{ $i + 1 }}</td>
                                <td class="fw-semibold">{{ $line->product_name_snapshot ?: $line->product_id }}</td>
                                <td>{{ $line->unit_name_snapshot ?: ($fl['unit_name'] ?? '—') }}</td>
                                <td>{{ $line->requested_qty }}</td>
                                <td>{{ $line->approved_qty ?? '—' }}</td>
                                <td>{{ $line->shipped_qty ?? '—' }}</td>
                                <td>{{ $line->received_qty ?? '—' }}</td>
                                <td>{{ $money($unitPrice) }}</td>
                                <td class="fw-bold">{{ $money($lineTotal) }}</td>
                                <td>{{ $line->discrepancy_qty ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-muted text-center py-6">—</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if (($fin['unpriced_lines'] ?? 0) > 0)
                <div class="alert alert-warning">{{ __('franchise::lang.supply_unpriced_warning') }}</div>
            @endif

            <h3 class="fs-section-title">{{ __('franchise::lang.supply_financial_summary') }}</h3>
            <div class="fs-totals">
                <div class="fs-totals-box">
                    <div class="row-line">
                        <span>{{ __('franchise::lang.supply_subtotal') }}</span>
                        <strong>{{ $money($fin['subtotal'] ?? 0) }}</strong>
                    </div>
                    <div class="row-line">
                        <span>{{ __('franchise::lang.supply_discount') }}</span>
                        <strong>{{ $money($fin['discount'] ?? 0) }}</strong>
                    </div>
                    <div class="row-line">
                        <span>{{ __('franchise::lang.supply_tax') }}</span>
                        <strong>{{ $money($fin['tax'] ?? 0) }}</strong>
                    </div>
                    <div class="row-line is-total">
                        <span>{{ __('franchise::lang.supply_total') }}</span>
                        <strong>{{ $money($fin['total'] ?? 0) }}</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="fs-doc">
        <div class="fs-doc-body">
            <h3 class="fs-section-title">{{ __('franchise::lang.supply_history_title') }}</h3>
            <p class="text-muted fs-7 fw-semibold mb-4">{{ __('franchise::lang.supply_history_table_hint') }}</p>
            <div class="table-responsive">
                <table class="table table-row-bordered align-middle gs-3 gy-3 fs-history-table">
                    <thead>
                        <tr>
                            <th style="width: 4rem">#</th>
                            <th>{{ __('franchise::lang.supply_history_at') }}</th>
                            <th>{{ __('franchise::lang.supply_history_event') }}</th>
                            <th>{{ __('franchise::lang.supply_history_status') }}</th>
                            <th>{{ __('franchise::lang.supply_history_actor') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($history as $i => $row)
                            <tr>
                                <td class="text-muted">{{ $i + 1 }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $row['at'] ?: '—' }}</div>
                                    @if (! empty($row['at_human']))
                                        <div class="text-muted fs-8">{{ $row['at_human'] }}</div>
                                    @endif
                                </td>
                                <td class="fw-semibold">
                                    {{ ($row['event'] ?? '') === 'created'
                                        ? __('franchise::lang.supply_history_created')
                                        : __('franchise::lang.supply_history_changed') }}
                                </td>
                                <td>
                                    <span class="{{ $statusBadgeClass($row['to_status'] ?? null) }}">
                                        {{ $row['to_label'] ?: ($row['to_status'] ?: '—') }}
                                    </span>
                                </td>
                                <td>{{ $row['actor_name'] ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-muted text-center py-8">{{ __('franchise::lang.supply_history_empty') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="action-panel" class="fs-action-panel d-none">
        <h5 class="fw-bold mb-3" id="action-panel-title"></h5>
        <div id="action-panel-body"></div>
        <div class="d-flex justify-content-end gap-2 mt-4">
            <button type="button" class="btn btn-light" id="action-panel-cancel">{{ __('franchise::lang.cancel') }}</button>
            <button type="button" class="btn btn-primary" id="action-panel-confirm">
                <span class="indicator-label">{{ __('franchise::lang.supply_confirm_action') }}</span>
                <span class="indicator-progress d-none">{{ __('franchise::lang.supply_processing') }}
                    <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                </span>
            </button>
        </div>
    </div>

    @if (! empty($availableActions))
        <div class="fs-actions-bar" id="detail-actions">
            @foreach ($availableActions as $action)
                <button type="button"
                        class="btn {{ $action === 'cancel' ? 'btn-light-danger' : 'btn-primary' }} detail-action-btn"
                        data-action="{{ $action }}">
                    {{ $actionLabels[$action] ?? $action }}
                </button>
            @endforeach
        </div>
    @endif
</div>
@endsection

@section('script')
<script>
(function () {
    const BOOT = @json($boot);
    const ORDER = @json($order);
    const AUTO_ACTION = @json($autoAction);
    const I18N = {
        locale: @json($locale === 'ar' ? 'ar' : 'en'),
        submit: @json(__('franchise::lang.supply_submit')),
        approve: @json(__('franchise::lang.supply_approve')),
        prepare: @json(__('franchise::lang.supply_prepare')),
        ship: @json(__('franchise::lang.supply_ship')),
        receive: @json(__('franchise::lang.supply_receive')),
        close: @json(__('franchise::lang.supply_close')),
        cancel: @json(__('franchise::lang.supply_cancel')),
        cancelReason: @json(__('franchise::lang.supply_cancel_reason')),
        approvalReason: @json(__('franchise::lang.supply_approval_reason')),
        shipRef: @json(__('franchise::lang.supply_ship_reference')),
        shipNotes: @json(__('franchise::lang.supply_ship_notes')),
        receiveWarn: @json(__('franchise::lang.supply_receive_short_warning')),
        confirm: @json(__('franchise::lang.supply_confirm_action')),
        actionFailed: @json(__('franchise::lang.supply_action_failed')),
        product: @json(__('franchise::lang.supply_product')),
        requestedQty: @json(__('franchise::lang.supply_requested_qty')),
        approvedQty: @json(__('franchise::lang.supply_approved_qty')),
        shippedQty: @json(__('franchise::lang.supply_shipped_qty')),
        receivedQty: @json(__('franchise::lang.supply_received_qty')),
        receiveExceeds: @json(__('franchise::lang.supply_receive_exceeds_shipped')),
        invoiceType: @json(__('sales::lang.invoice_type')),
        cash: @json(__('sales::lang.cash')),
        due: @json(__('sales::lang.due')),
        account: @json(__('accounting::lang.account')),
        selectAccount: @json(__('sales::lang.payment_account_select')),
        grantorAccountRequired: @json(__('franchise::lang.supply_grantor_account_required')),
        cashAccountRequired: @json(__('franchise::lang.supply_franchisee_cash_account_required')),
        dueAccountRequired: @json(__('franchise::lang.supply_franchisee_due_account_required')),
        paymentVouchers: @json(__('sales::lang.Payment vouchers')),
        paidAmount: @json(__('sales::lang.paid_amount')),
        paymentOn: @json(__('sales::lang.pament_on')),
        paymentAccountSelect: @json(__('sales::lang.payment_account_select')),
        zatcaNotice: @json(__('zatca::lang.sell_instant_sync_notice')),
        zatcaNotDraft: @json(__('zatca::lang.sell_instant_sync_not_draft')),
        zatcaNotConfigured: @json(__('zatca::lang.sell_instant_sync_not_configured')),
        invoiceNote: @json(__('sales::lang.invoice_note')),
        attachments: @json(__('sales::lang.attachments')),
        additionalNotes: @json(__('accounting::lang.additionalNotes')),
        uploadAttachment: @json(__('accounting::lang.upload_attachment')),
        uploadFile: @json(__('accounting::lang.upload_file')),
        paymentAccountNote: @json(__('sales::lang.payment_account_note')),
        zatcaSettingsBtn: @json(__('zatca::lang.sell_instant_sync_settings_btn')),
        zatcaSettingsUrl: @json(\Illuminate\Support\Facades\Route::has('zatca.settings.edit') ? route('zatca.settings.edit', ['tab' => 'operations']) : url('/zatca/settings?tab=operations')),
        creditNotice: @json(__('franchise::lang.supply_billing_credit_notice')),
    };

    const state = { currentOrder: ORDER, actionMode: null };

    function csrf() { return BOOT.csrf || ''; }
    function newIdemKey() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        return 'supply-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    }
    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }
    function bindApproveAttachments() {
        const zone = document.getElementById('supply-approve-dropzone');
        const input = document.getElementById('supply-approve-file');
        const hint = document.getElementById('supply-approve-upload-hint');
        if (!zone || !input) return;
        zone.addEventListener('click', () => input.click());
        input.addEventListener('change', () => {
            const names = Array.from(input.files || []).map((f) => f.name);
            if (hint) hint.textContent = names.length ? names.join(', ') : I18N.uploadFile;
        });
    }
    function toast(msg, icon) {
        if (window.Swal) {
            Swal.fire({ text: msg, icon: icon || 'success', timer: 2200, showConfirmButton: false });
        } else {
            alert(msg);
        }
    }
    function errMsg(payload, fallback) {
        if (!payload) return fallback || I18N.actionFailed;
        if (payload.message) return payload.message;
        if (payload.error) return payload.error;
        if (payload.errors) {
            const first = Object.values(payload.errors)[0];
            if (Array.isArray(first) && first[0]) return first[0];
        }
        return fallback || I18N.actionFailed;
    }
    async function api(url, options = {}) {
        const headers = Object.assign({
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf(),
        }, options.headers || {});
        if (options.json) headers['Content-Type'] = 'application/json';
        if (options.idempotent) headers['Idempotency-Key'] = newIdemKey();
        const res = await fetch(url, Object.assign({}, options, {
            headers,
            credentials: 'same-origin',
            body: options.json ? JSON.stringify(options.json) : options.body,
        }));
        let payload = null;
        try { payload = await res.json(); } catch (e) { payload = null; }
        if (!res.ok) {
            const err = new Error(errMsg(payload));
            err.status = res.status;
            err.payload = payload;
            throw err;
        }
        return payload;
    }

    function creditNoticeIconHtml() {
        return `<span class="ms-1" data-bs-toggle="tooltip" title="${esc(I18N.creditNotice)}"><i class="ki-outline ki-information-5 text-gray-500 fs-6"></i></span>`;
    }
    function initTooltips(root) {
        if (!window.bootstrap || !bootstrap.Tooltip) return;
        (root || document).querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
            bootstrap.Tooltip.getOrCreateInstance(el);
        });
    }
    function hideActionPanel() {
        state.actionMode = null;
        document.getElementById('action-panel')?.classList.add('d-none');
        const body = document.getElementById('action-panel-body');
        if (body) body.innerHTML = '';
    }

    function openActionPanel(mode) {
        const order = state.currentOrder;
        if (!order) return;
        state.actionMode = mode;
        const panel = document.getElementById('action-panel');
        const title = document.getElementById('action-panel-title');
        const body = document.getElementById('action-panel-body');
        const labels = {
            submit: I18N.submit, approve: I18N.approve, prepare: I18N.prepare, ship: I18N.ship,
            receive: I18N.receive, close: I18N.close, cancel: I18N.cancel
        };
        title.textContent = labels[mode] || mode;
        panel.classList.remove('d-none');
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

        if (mode === 'submit') {
            body.innerHTML = `<div class="text-muted d-inline-flex align-items-center">${esc(I18N.confirm || labels[mode])}${creditNoticeIconHtml()}</div>`;
            initTooltips(body);
            return;
        }
        if (mode === 'prepare' || mode === 'close') {
            body.innerHTML = `<div class="text-muted">${esc(I18N.confirm || labels[mode])}</div>`;
            return;
        }
        if (mode === 'cancel') {
            body.innerHTML = `<label class="form-label">${esc(I18N.cancelReason)}</label>
                <input type="text" class="form-control form-control-solid" id="action-cancel-reason" maxlength="500">`;
            return;
        }

        const lines = order.lines || [];
        if (mode === 'approve') {
            const zatca = BOOT.zatca || {};
            const zatcaOn = zatca.auto_sync_mode === 'instant';
            const zatcaHtml = zatcaOn ? `<div class="d-flex flex-wrap align-items-center gap-3 py-3 px-4 rounded-2 mb-5 fs-zatca-notice">
                <i class="ki-duotone ki-information-2 fs-2 text-gray-800 flex-shrink-0"><span class="path1"></span><span class="path2"></span><span class="path3"></span></i>
                <div class="flex-grow-1 fs-zatca-text min-w-200px">
                    ${esc(I18N.zatcaNotice)} <span class="fs-zatca-final">${esc(I18N.zatcaNotDraft)}</span>
                    ${zatca.is_configured ? '' : `<span class="d-block mt-1 text-danger fw-bold">${esc(I18N.zatcaNotConfigured)}</span>`}
                </div>
                <a href="${esc(I18N.zatcaSettingsUrl)}" class="btn btn-sm btn-light btn-active-light-primary flex-shrink-0 py-1 px-3">${esc(I18N.zatcaSettingsBtn)}</a>
            </div>` : '';
            body.innerHTML = `${zatcaHtml}
                <div class="mb-5">${creditNoticeIconHtml()}</div>
                <div class="table-responsive mb-5"><table class="table align-middle"><thead><tr>
                <th>${esc(I18N.product)}</th>
                <th>${esc(I18N.requestedQty)}</th>
                <th>${esc(I18N.approvedQty)}</th>
                <th>${esc(I18N.approvalReason)}</th>
            </tr></thead><tbody>
            ${lines.map((l) => `
                <tr data-line-id="${l.id}">
                    <td>${esc(l.product_name_snapshot || l.product_id)}</td>
                    <td class="req-qty">${esc(l.requested_qty)}</td>
                    <td><input type="number" min="0" step="any" class="form-control form-control-solid action-approved-qty" value="${l.requested_qty}"></td>
                    <td><input type="text" class="form-control form-control-solid action-approved-reason" maxlength="500"></td>
                </tr>`).join('')}
            </tbody></table></div>
                <div class="card-toolbar">
                <ul class="nav nav-tabs nav-line-tabs nav-stretch fs-6 border-0 fw-bold" role="tablist">
                    <li class="nav-item" role="presentation">
                        <a class="nav-link justify-content-center text-active-gray-800 active" id="supply-approve-notes-tab" data-bs-toggle="tab" href="#supply-approve-notes" role="tab">${esc(I18N.invoiceNote)}</a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a class="nav-link justify-content-center text-active-gray-800" id="supply-approve-attachments-tab" data-bs-toggle="tab" href="#supply-approve-attachments" role="tab">${esc(I18N.attachments)}</a>
                    </li>
                </ul>
                </div>
                <div class="tab-content">
                    <div class="card-body p-0 tab-pane fade show active" id="supply-approve-notes" role="tabpanel">
                        <textarea class="form-control form-control-solid mb-3" rows="5" id="action-invoice-note"></textarea>
                        <label class="fs-6 fw-semibold mb-2">${esc(I18N.additionalNotes)}</label>
                        <textarea class="form-control form-control-solid" rows="2" id="action-additional-notes"></textarea>
                    </div>
                    <div class="card-body p-0 tab-pane fade" id="supply-approve-attachments" role="tabpanel">
                        <div class="row row-cols-lg-12 my-3 g-10">
                            <div class="col-12">
                                <div class="dropzone dz-clickable py-11" style="padding: 8px 1.75rem;" id="supply-approve-dropzone">
                                    <div class="dz-message needsclick">
                                        <i class="ki-outline ki-file-up fs-2hx text-primary mx-2"></i>
                                        <div class="ms-4" style="text-align: justify">
                                            <h3 class="dfs-5 fw-bold text-gray-900 mb-1 fs-6">${esc(I18N.uploadAttachment)}</h3>
                                            <span id="supply-approve-upload-hint" class="fw-semibold fs-6 text-muted">${esc(I18N.uploadFile)}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <input type="file" id="supply-approve-file" name="attachment" style="display: none;">
                        </div>
                    </div>
                </div>`;
            bindApproveAttachments();
            initTooltips(body);
            return;
        }
        if (mode === 'ship') {
            body.innerHTML = `
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label">${esc(I18N.shipRef)}</label>
                        <input type="text" id="action-ship-ref" class="form-control form-control-solid" maxlength="128"></div>
                    <div class="col-md-6"><label class="form-label">${esc(I18N.shipNotes)}</label>
                        <input type="text" id="action-ship-notes" class="form-control form-control-solid"></div>
                </div>
                <div class="table-responsive"><table class="table align-middle"><thead><tr>
                    <th>${esc(I18N.product)}</th>
                    <th>${esc(I18N.approvedQty)}</th>
                    <th>${esc(I18N.shippedQty)}</th>
                </tr></thead><tbody>
                ${lines.map((l) => {
                    const max = l.approved_qty != null ? l.approved_qty : l.requested_qty;
                    return `<tr data-line-id="${l.id}">
                        <td>${esc(l.product_name_snapshot || l.product_id)}</td>
                        <td>${esc(max)}</td>
                        <td><input type="number" min="0" step="any" class="form-control form-control-solid action-shipped-qty" value="${max}"></td>
                    </tr>`;
                }).join('')}
                </tbody></table></div>`;
            return;
        }
        if (mode === 'receive') {
            body.innerHTML = `<div class="alert alert-light-warning">${esc(I18N.receiveWarn)}</div>
                <div class="table-responsive"><table class="table align-middle"><thead><tr>
                    <th>${esc(I18N.product)}</th>
                    <th>${esc(I18N.shippedQty)}</th>
                    <th>${esc(I18N.receivedQty)}</th>
                </tr></thead><tbody>
                ${lines.map((l) => {
                    const shipped = Number(l.shipped_qty || 0);
                    return `<tr data-line-id="${l.id}" data-shipped="${shipped}">
                        <td>${esc(l.product_name_snapshot || l.product_id)}</td>
                        <td>${esc(shipped)}</td>
                        <td><input type="number" min="0" max="${BOOT.is_franchisee ? shipped : ''}" step="any" class="form-control form-control-solid action-received-qty" value="${shipped}"></td>
                    </tr>`;
                }).join('')}
                </tbody></table></div>`;
        }
        initTooltips(body);
    }

    async function confirmAction() {
        const order = state.currentOrder;
        const mode = state.actionMode;
        if (!order || !mode) return;
        const btn = document.getElementById('action-panel-confirm');
        const label = btn.querySelector('.indicator-label');
        const progress = btn.querySelector('.indicator-progress');
        btn.disabled = true;
        label.classList.add('d-none');
        progress.classList.remove('d-none');
        try {
            let url = `${BOOT.routes.show}/${order.id}/${mode}`;
            let json = {};
            if (mode === 'cancel') {
                json = { reason: document.getElementById('action-cancel-reason')?.value || null };
            } else if (mode === 'submit') {
                json = {};
            } else if (mode === 'approve') {
                const approvals = [];
                document.querySelectorAll('#action-panel-body tr[data-line-id]').forEach((tr) => {
                    approvals.push({
                        line_id: Number(tr.dataset.lineId),
                        approved_qty: Number(tr.querySelector('.action-approved-qty')?.value || 0),
                        reason: tr.querySelector('.action-approved-reason')?.value || null,
                    });
                });
                json = {
                    approvals,
                    invoice_note: document.getElementById('action-invoice-note')?.value || null,
                    additionalNotes: document.getElementById('action-additional-notes')?.value || null,
                };
            } else if (mode === 'ship') {
                const shipments = [];
                document.querySelectorAll('#action-panel-body tr[data-line-id]').forEach((tr) => {
                    shipments.push({
                        line_id: Number(tr.dataset.lineId),
                        shipped_qty: Number(tr.querySelector('.action-shipped-qty')?.value || 0),
                    });
                });
                json = {
                    shipments,
                    ship_reference: document.getElementById('action-ship-ref')?.value || null,
                    ship_notes: document.getElementById('action-ship-notes')?.value || null,
                };
            } else if (mode === 'receive') {
                const receipts = [];
                document.querySelectorAll('#action-panel-body tr[data-line-id]').forEach((tr) => {
                    const received = Number(tr.querySelector('.action-received-qty')?.value || 0);
                    const shipped = Number(tr.dataset.shipped || 0);
                    if (BOOT.is_franchisee && received > shipped) {
                        throw new Error(I18N.receiveExceeds);
                    }
                    receipts.push({ line_id: Number(tr.dataset.lineId), received_qty: received });
                });
                json = { receipts };
            }

            const res = await api(url, { method: 'POST', json, idempotent: true });
            toast(res.message || 'OK', 'success');
            window.location.href = `${BOOT.routes.show}/${order.id}`;
        } catch (e) {
            toast(e.message || I18N.actionFailed, 'error');
        } finally {
            btn.disabled = false;
            label.classList.remove('d-none');
            progress.classList.add('d-none');
        }
    }

    document.getElementById('detail-actions')?.addEventListener('click', (e) => {
        const btn = e.target.closest('.detail-action-btn');
        if (btn) openActionPanel(btn.dataset.action);
    });
    document.getElementById('action-panel-cancel')?.addEventListener('click', hideActionPanel);
    document.getElementById('action-panel-confirm')?.addEventListener('click', confirmAction);

    if (AUTO_ACTION) {
        openActionPanel(AUTO_ACTION);
    }
    initTooltips(document);
})();
</script>
@endsection
