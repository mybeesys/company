@extends('layouts.app')

@section('title', __('franchise::lang.supply_tab'))

@php
    $boot = $supplyBoot ?? [];
    $isFranchisee = (bool) ($boot['is_franchisee'] ?? false);
    $canCreate = (bool) ($boot['can_create'] ?? false);
    $statuses = $boot['statuses'] ?? [];
    $isRtl = app()->getLocale() === 'ar';
@endphp

@section('css')
@include('franchise::partials.select2-css')
<style>
    .franchise-supply-index {
        --si-brand: var(--bs-primary, #e9b71f);
        --si-line: #ece7d8;
        --si-soft: #fbf8ef;
    }
    .franchise-supply-index .si-hero {
        border: 1px solid var(--si-line);
        border-radius: 1.25rem;
        padding: 1.45rem 1.65rem;
        background:
            radial-gradient(900px 220px at 100% -30%, color-mix(in srgb, var(--si-brand) 20%, transparent), transparent 58%),
            linear-gradient(160deg, #fff 0%, var(--si-soft) 100%);
        margin-bottom: 1.35rem;
        box-shadow: 0 12px 28px rgba(30, 33, 41, 0.045);
    }
    .franchise-supply-index .si-panel {
        border: 1px solid var(--si-line);
        border-radius: 1.2rem;
        background: #fff;
        box-shadow: 0 10px 26px rgba(30, 33, 41, 0.04);
        overflow: hidden;
    }
</style>
@endsection

@section('content')
<div class="container-fluid py-3 franchise-supply-index franchise-select2-scope" id="franchise-supply-app" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    <div class="si-hero">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <h1 class="fs-2x fw-bolder text-gray-900 mb-2">{{ __('franchise::lang.supply_tab') }}</h1>
                <p class="text-muted mb-0 fs-6">{{ __('franchise::lang.supply_tab_hint') }}</p>
            </div>
            @if ($canCreate)
                <a href="{{ route('franchise.supply.create') }}" class="btn btn-primary" id="supply-btn-create">
                    <i class="ki-outline ki-plus fs-3 me-1"></i>
                    {{ __('franchise::lang.supply_new_order') }}
                </a>
            @endif
        </div>
    </div>

    <div class="si-panel card card-flush mb-4">
        <div class="card-body py-4">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">{{ __('franchise::lang.supply_filter_status') }}</label>
                    <select id="supply-filter-status" class="form-select form-select-solid js-franchise-select2">
                        <option value="">{{ __('franchise::lang.supply_filter_all_statuses') }}</option>
                        @foreach ($statuses as $st)
                            <option value="{{ $st }}">{{ __('franchise::lang.supply_status_'.$st) }}</option>
                        @endforeach
                    </select>
                </div>
                @unless ($isFranchisee)
                    <div class="col-md-3">
                        <label class="form-label">{{ __('franchise::lang.supply_filter_company') }}</label>
                        <select id="supply-filter-company" class="form-select form-select-solid js-franchise-select2">
                            <option value="">{{ __('franchise::lang.supply_filter_all_statuses') }}</option>
                        </select>
                    </div>
                @endunless
                <div class="col-md-3">
                    <label class="form-label">{{ __('franchise::lang.supply_filter_search') }}</label>
                    <input type="text" id="supply-filter-q" class="form-control form-control-solid" placeholder="FSO-…">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="button" class="btn btn-light-primary flex-grow-1" id="supply-filter-apply">
                        {{ __('franchise::lang.supply_filter_apply') }}
                    </button>
                    <button type="button" class="btn btn-light" id="supply-filter-reset">
                        {{ __('franchise::lang.supply_filter_reset') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="si-panel card card-flush">
        <div class="card-body pt-0">
            <div class="table-responsive">
                <table class="table table-row-bordered align-middle gs-3 gy-3">
                    <thead>
                        <tr class="fw-bold text-muted">
                            <th>{{ __('franchise::lang.supply_reference') }}</th>
                            <th>{{ __('franchise::lang.supply_status') }}</th>
                            <th>{{ __('franchise::lang.supply_company') }}</th>
                            <th>{{ __('franchise::lang.supply_establishment') }}</th>
                            <th>{{ __('franchise::lang.supply_billing_status') }}</th>
                            <th>{{ __('franchise::lang.supply_discrepancy') }}</th>
                            <th class="text-end">{{ __('franchise::lang.supply_actions') }}</th>
                        </tr>
                    </thead>
                    <tbody id="franchise-supply-rows">
                        <tr>
                            <td colspan="7" class="text-muted">{{ __('franchise::lang.supply_loading') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-3" id="supply-pagination" style="display:none!important">
                <div class="text-muted small" id="supply-pagination-label"></div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-light" id="supply-page-prev">{{ __('franchise::lang.supply_prev') }}</button>
                    <button type="button" class="btn btn-sm btn-light" id="supply-page-next">{{ __('franchise::lang.supply_next') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
@include('franchise::partials.select2-js')
<script>
(function () {
    const BOOT = @json($boot);
    const I18N = {
        loading: @json(__('franchise::lang.supply_loading')),
        empty: @json(__('franchise::lang.supply_empty')),
        loadFailed: @json(__('franchise::lang.supply_load_failed')),
        view: @json(__('franchise::lang.supply_view_details')),
        submit: @json(__('franchise::lang.supply_submit')),
        approve: @json(__('franchise::lang.supply_approve')),
        prepare: @json(__('franchise::lang.supply_prepare')),
        ship: @json(__('franchise::lang.supply_ship')),
        receive: @json(__('franchise::lang.supply_receive')),
        close: @json(__('franchise::lang.supply_close')),
        cancel: @json(__('franchise::lang.supply_cancel')),
        discrepancy: @json(__('franchise::lang.supply_discrepancy')),
        pagination: @json(__('franchise::lang.supply_pagination')),
        billingNone: @json(__('franchise::lang.supply_billing_none')),
        billingDraft: @json(__('franchise::lang.supply_billing_draft_pending')),
        billingPosted: @json(__('franchise::lang.supply_billing_posted')),
        locale: @json(app()->getLocale() === 'ar' ? 'ar' : 'en'),
        status: {
            draft: @json(__('franchise::lang.supply_status_draft')),
            submitted: @json(__('franchise::lang.supply_status_submitted')),
            approved: @json(__('franchise::lang.supply_status_approved')),
            partially_approved: @json(__('franchise::lang.supply_status_partially_approved')),
            preparing: @json(__('franchise::lang.supply_status_preparing')),
            shipped: @json(__('franchise::lang.supply_status_shipped')),
            partially_received: @json(__('franchise::lang.supply_status_partially_received')),
            received: @json(__('franchise::lang.supply_status_received')),
            closed: @json(__('franchise::lang.supply_status_closed')),
            cancelled: @json(__('franchise::lang.supply_status_cancelled')),
        }
    };

    const state = { page: 1, lastPage: 1 };
    const rowsEl = document.getElementById('franchise-supply-rows');
    const paginationEl = document.getElementById('supply-pagination');

    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }
    function statusLabel(st) { return I18N.status[st] || st || '—'; }
    function statusBadge(st) {
        const map = {
            draft: 'badge-light',
            submitted: 'badge-light-primary',
            approved: 'badge-light-success',
            partially_approved: 'badge-light-warning',
            preparing: 'badge-light-info',
            shipped: 'badge-light-info',
            partially_received: 'badge-light-warning',
            received: 'badge-light-success',
            closed: 'badge-light-dark',
            cancelled: 'badge-light-danger',
        };
        return `<span class="badge ${map[st] || 'badge-light'}">${esc(statusLabel(st))}</span>`;
    }
    function billingLabel(v) {
        if (!v || v === 'none') return I18N.billingNone;
        if (v === 'draft_pending') return I18N.billingDraft;
        if (v === 'posted') return I18N.billingPosted;
        return v;
    }
    function companyName(c) {
        if (!c) return '—';
        return I18N.locale === 'ar' ? (c.name_ar || c.name_en || c.id) : (c.name_en || c.name_ar || c.id);
    }
    function establishmentName(e) {
        if (!e) return '—';
        return I18N.locale === 'ar' ? (e.name || e.name_en || e.id) : (e.name_en || e.name || e.id);
    }

    async function api(url) {
        const res = await fetch(url, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });
        let payload = null;
        try { payload = await res.json(); } catch (e) { payload = null; }
        if (!res.ok) throw new Error(I18N.loadFailed);
        return payload;
    }

    function listUrl() {
        const params = new URLSearchParams({ ajax: '1', page: String(state.page), per_page: '20' });
        const st = document.getElementById('supply-filter-status')?.value || '';
        const q = document.getElementById('supply-filter-q')?.value || '';
        const company = document.getElementById('supply-filter-company')?.value || '';
        if (st) params.set('status', st);
        if (q.trim()) params.set('q', q.trim());
        if (company) params.set('franchise_company_id', company);
        return BOOT.routes.index + '?' + params.toString();
    }

    function availableActions(order) {
        const st = order.status;
        const isF = !!BOOT.is_franchisee;
        const acts = [];
        if (st === 'draft' && BOOT.can_create) acts.push('submit');
        if (st === 'submitted' && !isF && BOOT.can_update) acts.push('approve');
        if ((st === 'approved' || st === 'partially_approved') && !isF && BOOT.can_update) {
            acts.push('prepare');
            acts.push('ship');
        }
        if (st === 'preparing' && !isF && BOOT.can_update) acts.push('ship');
        if ((st === 'shipped' || st === 'partially_received') && BOOT.can_update) acts.push('receive');
        if ((st === 'received' || st === 'partially_received') && !isF && BOOT.can_update) acts.push('close');
        if ((BOOT.cancellable || []).includes(st) && BOOT.can_delete) acts.push('cancel');
        return acts;
    }

    function renderRows(rows) {
        if (!rows.length) {
            rowsEl.innerHTML = `<tr><td colspan="7" class="text-muted">${esc(I18N.empty)}</td></tr>`;
            return;
        }
        rowsEl.innerHTML = rows.map((o) => {
            const disc = o.discrepancy_summary && o.discrepancy_summary.has_discrepancy
                ? `<span class="badge badge-light-warning">${esc(I18N.discrepancy)}</span>`
                : '—';
            const acts = availableActions(o).map((a) => {
                const labels = {submit:I18N.submit, approve:I18N.approve, prepare:I18N.prepare, ship:I18N.ship, receive:I18N.receive, close:I18N.close, cancel:I18N.cancel};
                return `<a href="${BOOT.routes.show}/${o.id}?action=${encodeURIComponent(a)}" class="btn btn-sm btn-light-primary">${esc(labels[a] || a)}</a>`;
            }).join(' ');
            return `<tr>
                <td class="fw-bold"><a href="${BOOT.routes.show}/${o.id}" class="text-gray-900 text-hover-primary">${esc(o.reference_no || '')}</a></td>
                <td>${statusBadge(o.status)}</td>
                <td>${esc(companyName(o.company))}</td>
                <td>${esc(establishmentName(o.establishment) || o.establishment_id || '—')}</td>
                <td>${esc(billingLabel(o.billing_status))}</td>
                <td>${disc}</td>
                <td class="text-end">
                    <a href="${BOOT.routes.show}/${o.id}" class="btn btn-sm btn-light me-1">${esc(I18N.view)}</a>
                    ${acts}
                </td>
            </tr>`;
        }).join('');
    }

    async function loadList() {
        rowsEl.innerHTML = `<tr><td colspan="7" class="text-muted">${esc(I18N.loading)}</td></tr>`;
        try {
            const payload = await api(listUrl());
            const page = payload.data || {};
            state.page = page.current_page || 1;
            state.lastPage = page.last_page || 1;
            renderRows(page.data || []);
            const label = I18N.pagination
                .replace(':page', String(state.page))
                .replace(':last', String(state.lastPage))
                .replace(':total', String(page.total || 0));
            document.getElementById('supply-pagination-label').textContent = label;
            paginationEl.style.setProperty('display', 'flex', 'important');
            document.getElementById('supply-page-prev').disabled = state.page <= 1;
            document.getElementById('supply-page-next').disabled = state.page >= state.lastPage;
        } catch (e) {
            rowsEl.innerHTML = `<tr><td colspan="7" class="text-danger">${esc(I18N.loadFailed)}</td></tr>`;
        }
    }

    async function loadCompanies() {
        const filter = document.getElementById('supply-filter-company');
        if (!filter) return;
        const payload = await api(BOOT.routes.companies);
        const opts = (payload.data || []).map((c) => `<option value="${c.id}">${esc(companyName(c))}</option>`).join('');
        filter.innerHTML = `<option value="">${esc(@json(__('franchise::lang.supply_filter_all_statuses')))}</option>` + opts;
        if (window.MyBeeFranchiseSelect2) window.MyBeeFranchiseSelect2.refresh(filter);
    }

    document.getElementById('supply-filter-apply')?.addEventListener('click', () => { state.page = 1; loadList(); });
    document.getElementById('supply-filter-reset')?.addEventListener('click', () => {
        const setVal = window.MyBeeFranchiseSelect2 && window.MyBeeFranchiseSelect2.setValue;
        if (setVal) setVal(document.getElementById('supply-filter-status'), '');
        else document.getElementById('supply-filter-status').value = '';
        const c = document.getElementById('supply-filter-company');
        if (c) {
            if (setVal) setVal(c, '');
            else c.value = '';
        }
        document.getElementById('supply-filter-q').value = '';
        state.page = 1; loadList();
    });
    document.getElementById('supply-page-prev')?.addEventListener('click', () => { if (state.page > 1) { state.page--; loadList(); } });
    document.getElementById('supply-page-next')?.addEventListener('click', () => { if (state.page < state.lastPage) { state.page++; loadList(); } });

    (async function init() {
        if (window.MyBeeFranchiseSelect2) window.MyBeeFranchiseSelect2.initAll();
        try { await loadCompanies(); } catch (e) {}
        await loadList();

        const deepParams = new URLSearchParams(window.location.search);
        const deepOrderId = deepParams.get('order_id');
        if (deepOrderId) {
            window.location.href = BOOT.routes.show + '/' + deepOrderId;
        }
    })();
})();
</script>
@endsection
