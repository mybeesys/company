@extends('layouts.app')

@section('title', __('franchise::lang.supply_new_order'))

@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
    $boot = $supplyBoot ?? [];
    $isFranchisee = (bool) ($boot['is_franchisee'] ?? false);
@endphp

@section('css')
    @include('franchise::partials.select2-css')
    <style>
        .dropend .dropdown-toggle::after { border-left: 0; border-right: 0; }
        .custom-height { height: 35px; width: 60%; }
        .custom-header { background-color: #f1f1f4 !important; min-height: 50px !important; }
        .table.gy-4 td { padding-left: 2px; }
        #unit + .select2-container { width: max-content !important; }
        #salesTable tbody tr.sales-line-row { cursor: default; }
        .franchise-supply-create .select2-container { min-width: 140px; }
        .tooltip-inner { max-width: 22rem; text-align: start; }
    </style>
@endsection

@section('content')
<div class="franchise-supply-create franchise-select2-scope" id="franchise-supply-create" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    <div class="container">
        <div class="row">
            <div class="col-6">
                <div class="d-flex align-items-center gap-2 gap-lg-3">
                    <h1>
                        {{ __('franchise::lang.supply_new_order') }}
                        <span class="text-gray-600 fs-5"> — {{ __('franchise::lang.supply_create_page_hint') }}</span>
                    </h1>
                </div>
            </div>
            <div class="col-6 d-flex justify-content-end align-items-start">
                <a href="{{ route('franchise.supply.index') }}" class="btn btn-light">
                    {{ __('franchise::lang.back') }}
                </a>
            </div>
        </div>
    </div>

    <div class="separator d-flex flex-center my-3">
        <span class="text-uppercase bg-body fs-7 fw-semibold text-muted px-3"></span>
    </div>

    <div class="row">
        <div class="col-sm">
            <div class="card" data-section="contact" style="border: 0; box-shadow: none">
                <div class="container">
                    <div class="text-muted fw-semibold fs-8 mb-4 d-inline-flex align-items-center">
                        {{ __('franchise::lang.supply_create_destination_section') }}
                        <x-form.field-hint :hint="__('franchise::lang.supply_billing_credit_notice')" />
                    </div>
                    @unless ($isFranchisee)
                        <div class="d-flex align-items-center mb-5">
                            <label class="fs-6 fw-semibold mb-2 required" style="width: 150px;">{{ __('franchise::lang.supply_company') }}</label>
                            <select id="create-company" class="form-select form-select-solid select-2" style="padding: 7px; width: 60% !important"
                                    data-placeholder="{{ __('franchise::lang.supply_select_company') }}"></select>
                        </div>
                    @endunless
                    <div class="d-flex align-items-center mb-5">
                        <label class="fs-6 fw-semibold mb-2 required" style="width: 150px;">{{ __('franchise::lang.supply_establishment') }}</label>
                        <select id="create-establishment" class="form-select form-select-solid select-2" style="padding: 7px; width: 60% !important"
                                data-placeholder="{{ __('franchise::lang.supply_select_establishment') }}"></select>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6">
            <div class="d-flex align-items-start mb-5">
                <label class="fs-6 fw-semibold mb-2 me-3" style="width: 100px;">{{ __('franchise::lang.supply_notes') }}</label>
                <textarea id="create-notes" class="form-control form-control-solid" rows="3" style="width: 60%;"
                          placeholder="{{ __('franchise::lang.supply_notes_placeholder') }}"></textarea>
            </div>
        </div>
    </div>

    <div class="separator d-flex flex-center my-6">
        <span class="text-uppercase bg-body fs-7 fw-semibold text-muted px-3"></span>
    </div>

    <div class="card mb-5 mb-xl-8" @if ($isRtl) dir="rtl" @endif>
        <div class="card-header border-0 p-0">
            <h3 class="card-title align-items-start flex-column">
                <span class="card-label fw-bold fs-3 mb-1">{{ __('franchise::lang.supply_create_lines_section') }}</span>
            </h3>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle gs-0 gy-4 text-center" id="salesTable">
                    <thead>
                        <tr class="fw-bold text-muted bg-light">
                            <th class="min-w-280px">@lang('sales::lang.product')</th>
                            <th class="min-w-80px">@lang('sales::lang.qty') / @lang('sales::lang.unit')</th>
                            <th class="min-w-190px">@lang('sales::lang.unit_price')</th>
                            <th class="min-w-125px">@lang('sales::lang.total_before_vat')</th>
                            <th class="min-w-10px">@lang('sales::lang.inclusive')</th>
                            <th class="min-w-200px">@lang('sales::lang.vat_percentage')</th>
                            <th class="min-w-50px">@lang('sales::lang.vat_value')</th>
                            <th class="min-w-125px">@lang('sales::lang.amount')</th>
                            <th class="min-w-25px"></th>
                        </tr>
                    </thead>
                    <tbody id="create-lines-body"></tbody>
                    <tfoot>
                        <tr>
                            <td colspan="1" class="total">
                                <a class="btn btn-xs btn-default text-primary" id="create-add-line" href="javascript:void(0)">
                                    <i class="ki-outline ki-plus fs-2"></i>
                                    @lang('accounting::lang.new_row')
                                </a>
                                <span class="d-none">{{ __('franchise::lang.supply_add_new_line') }}</span>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div id="create-unpriced-alert" class="alert alert-warning d-none mx-3"></div>

        <div class="card-body p-0 mt-5 d-flex flex-column">
            <div class="card-p pt-0 bg-body flex-grow-1">
                <div class="d-flex flex-column flex-grow-1">
                    <div class="fw-bold fs-5 mb-3">{{ __('franchise::lang.supply_financial_summary') }}</div>
                    <div class="d-flex flex-wrap sc-summary-cards" id="create-financial-summary"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="separator d-flex flex-center my-6">
        <span class="text-uppercase bg-body fs-7 fw-semibold text-muted px-3"></span>
    </div>

    <div class="row">
        <div class="col-sm-4">
            <div class="btn-group">
                <button type="button" class="btn btn-primary fv-row flex-md-root text-center min-w-150px mw-250px" id="create-save-submit">
                    <span class="indicator-label">{{ __('franchise::lang.supply_save_submit') }}</span>
                    <span class="indicator-progress d-none">{{ __('franchise::lang.supply_processing') }}
                        <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                    </span>
                </button>
                <button type="button" class="btn btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="visually-hidden">Toggle Dropdown</span>
                </button>
                <ul class="dropdown-menu p-5">
                    <li>
                        <button type="button" class="dropdown-item" id="create-save-draft">
                            <span class="indicator-label">{{ __('franchise::lang.supply_save_draft') }}</span>
                            <span class="indicator-progress d-none">{{ __('franchise::lang.supply_processing') }}
                                <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                            </span>
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
<script>
(function () {
    const BOOT = @json($boot);
    const I18N = {
        selectProduct: @json(__('sales::lang.select_products')),
        selectUnit: @json(__('sales::lang.unit')),
        selectTax: @json(__('sales::lang.tax_vat.E')),
        lineRequired: @json(__('franchise::lang.supply_line_required')),
        actionFailed: @json(__('franchise::lang.supply_action_failed')),
        remove: @json(__('franchise::lang.supply_remove_line')),
        subtotal: @json(__('sales::lang.total_before_vat')),
        tax: @json(__('sales::lang.vat_value')),
        total: @json(__('sales::lang.amount')),
        currency: @json($boot['currency'] ?? __('franchise::lang.sar')),
        unpricedWarning: @json(__('franchise::lang.supply_unpriced_warning')),
        selectEstablishment: @json(__('franchise::lang.supply_select_establishment')),
        selectCompany: @json(__('franchise::lang.supply_select_company')),
        unitPrice: @json(__('franchise::lang.supply_unit_price')),
    };

    const state = { companies: [], products: [] };
    let lineIdx = 0;

    function csrf() { return BOOT.csrf || ''; }
    function newIdemKey() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        return 'supply-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    }
    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }
    function companyName(c) {
        if (!c) return '—';
        return BOOT.locale === 'ar' ? (c.name_ar || c.name_en || c.id) : (c.name_en || c.name_ar || c.id);
    }
    function establishmentName(e) {
        if (!e) return '—';
        return BOOT.locale === 'ar' ? (e.name || e.name_en || e.id) : (e.name_en || e.name || e.id);
    }
    function productName(p) {
        return BOOT.locale === 'ar' ? (p.name_ar || p.name_en || p.id) : (p.name_en || p.name_ar || p.id);
    }
    function money(n) {
        const v = Number(n);
        if (!isFinite(v)) return '0.00';
        return (Math.round((v + Number.EPSILON) * 100) / 100).toFixed(2);
    }
    function round2(n) {
        return Math.round((Number(n) + Number.EPSILON) * 100) / 100;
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

    function productById(id) {
        return (state.products || []).find((x) => String(x.id) === String(id));
    }
    function productDefaultPrice(productId) {
        const p = productById(productId);
        if (!p) return 0;
        const v = p.default_unit_price != null ? Number(p.default_unit_price) : Number(p.price || 0);
        return isFinite(v) && v > 0 ? v : 0;
    }
    function defaultTaxAmount() {
        const taxes = BOOT.taxes || [];
        const marked = taxes.find((t) => t.default);
        if (marked) return Number(marked.amount || 0);
        const fifteen = taxes.find((t) => Number(t.amount) === 15);
        return fifteen ? 15 : Number(taxes[0]?.amount || 0);
    }
    function taxOptionsHtml(selected) {
        const taxes = BOOT.taxes || [];
        if (!taxes.length) {
            const val = selected == null ? defaultTaxAmount() : selected;
            return `<option value="0">0%</option><option value="15" ${Number(val) === 15 ? 'selected' : ''}>15%</option>`;
        }
        const chosen = selected == null ? defaultTaxAmount() : selected;
        return taxes.map((t) => {
            const amount = Number(t.amount || 0);
            const label = BOOT.locale === 'ar' ? (t.name || t.name_en || amount) : (t.name_en || t.name || amount);
            const sel = Number(chosen) === amount ? 'selected' : '';
            return `<option value="${amount}" ${sel}>${esc(label)}</option>`;
        }).join('');
    }
    function unitOptionsHtml(product, selectedId) {
        const units = (product && product.units) ? product.units : [];
        let html = `<option value="">${esc(I18N.selectUnit)}</option>`;
        units.forEach((u) => {
            const sel = selectedId != null && String(u.id) === String(selectedId) ? 'selected' : '';
            html += `<option value="${u.id}" ${sel}>${esc(u.name)}</option>`;
        });
        return html;
    }
    function defaultUnitId(product) {
        if (!product || !product.units || !product.units.length) return '';
        const d = product.units.find((u) => u.default) || product.units.find((u) => u.primary) || product.units[0];
        return d ? d.id : '';
    }
    function productOptionsHtml(selectedId) {
        return `<option value="">${esc(I18N.selectProduct)}</option>` + (state.products || []).map((p) => {
            const sel = String(p.id) === String(selectedId || '') ? 'selected' : '';
            const sku = p.SKU ? ` - ${p.SKU}` : '';
            return `<option value="${p.id}" ${sel} data-price="${esc(p.default_unit_price || 0)}">${esc(productName(p) + sku)}</option>`;
        }).join('');
    }

    function lineTax(qty, unitPrice, rate, inclusive) {
        qty = Number(qty) || 0;
        unitPrice = Number(unitPrice) || 0;
        rate = Number(rate) || 0;
        const entered = round2(qty * unitPrice);
        if (inclusive && rate > 0) {
            const gross = entered;
            const net = round2(gross / (1 + rate / 100));
            return { net, vat: round2(Math.max(0, gross - net)), gross };
        }
        if (!(rate > 0) || !(qty > 0)) {
            return { net: entered, vat: 0, gross: entered };
        }
        const unitGross = round2((entered / qty) * (1 + rate / 100));
        const gross = round2(unitGross * qty);
        return { net: entered, vat: round2(Math.max(0, gross - entered)), gross };
    }

    function summaryCardsHtml(subtotal, tax, total) {
        const card = (label, value) => `
            <div class="border border-gray-300 border-dashed rounded min-w-125px py-3 px-4 me-6 mb-3">
                <div class="d-flex align-items-center">
                    <div class="fs-2 fw-bold">${esc(money(value))}</div>
                    <span class="fw-semibold mx-2 text-muted fs-7">${esc(I18N.currency)}</span>
                </div>
                <div class="fw-semibold fs-4 text-gray-900">${esc(label)}</div>
            </div>`;
        return card(I18N.subtotal, subtotal) + card(I18N.tax, tax) + card(I18N.total, total);
    }

    function refreshCreateFinancialSummary() {
        let subtotal = 0;
        let tax = 0;
        let total = 0;
        let unpriced = 0;
        document.querySelectorAll('#create-lines-body tr').forEach((tr) => {
            const qty = Number(tr.querySelector('.create-line-qty')?.value || 0);
            const price = Number(tr.querySelector('.create-line-price')?.value || 0);
            const rate = Number(tr.querySelector('.create-line-tax')?.value || 0);
            const inclusive = !!tr.querySelector('.create-line-inclusive')?.checked;
            const taxed = lineTax(qty, price, rate, inclusive);
            const netEl = tr.querySelector('.total_before_vat-field');
            const vatEl = tr.querySelector('.vat_value-field');
            const grossEl = tr.querySelector('.total_after_vat-field');
            if (netEl) netEl.value = money(taxed.net);
            if (vatEl) vatEl.value = money(taxed.vat);
            if (grossEl) grossEl.value = money(taxed.gross);
            subtotal += taxed.net;
            tax += taxed.vat;
            total += taxed.gross;
            if (!(price > 0)) unpriced++;
        });
        const box = document.getElementById('create-financial-summary');
        if (box) box.innerHTML = summaryCardsHtml(subtotal, tax, total);
        const warn = document.getElementById('create-unpriced-alert');
        if (warn) {
            if (unpriced > 0) {
                warn.classList.remove('d-none');
                warn.textContent = I18N.unpricedWarning;
            } else {
                warn.classList.add('d-none');
                warn.textContent = '';
            }
        }
    }

    function applyProductToRow(tr, productId) {
        const product = productById(productId);
        const priceInput = tr.querySelector('.create-line-price');
        const unitSel = tr.querySelector('.create-line-unit');
        const taxSel = tr.querySelector('.create-line-tax');
        if (priceInput && !priceInput.dataset.manual) {
            priceInput.value = money(productDefaultPrice(productId));
        }
        if (unitSel) {
            const current = unitSel.value;
            unitSel.innerHTML = unitOptionsHtml(product, current || defaultUnitId(product));
            if (!current) unitSel.value = defaultUnitId(product);
        }
        if (taxSel && product && product.tax_amount != null && !taxSel.dataset.manual) {
            const amount = Number(product.tax_amount);
            if ([...taxSel.options].some((o) => Number(o.value) === amount)) {
                taxSel.value = String(amount);
            }
        }
        refreshCreateFinancialSummary();
    }

    function bindCreateLineEvents(tr) {
        const productSel = tr.querySelector('.create-line-product');
        const qtyInput = tr.querySelector('.create-line-qty');
        const priceInput = tr.querySelector('.create-line-price');
        const taxSel = tr.querySelector('.create-line-tax');
        const inclusive = tr.querySelector('.create-line-inclusive');
        const onProduct = () => applyProductToRow(tr, productSel?.value);
        productSel?.addEventListener('change', onProduct);
        qtyInput?.addEventListener('input', refreshCreateFinancialSummary);
        priceInput?.addEventListener('input', () => {
            priceInput.dataset.manual = '1';
            refreshCreateFinancialSummary();
        });
        taxSel?.addEventListener('change', () => {
            taxSel.dataset.manual = '1';
            refreshCreateFinancialSummary();
        });
        inclusive?.addEventListener('change', refreshCreateFinancialSummary);
        if (window.jQuery && productSel) {
            jQuery(productSel).on('select2:select select2:clear', onProduct);
        }
    }

    function addCreateLine(productId, qty, unitPrice) {
        const body = document.getElementById('create-lines-body');
        const idx = lineIdx++;
        const tr = document.createElement('tr');
        tr.className = 'sales-line-row';
        const price = unitPrice != null ? Number(unitPrice) : productDefaultPrice(productId);
        const product = productById(productId);
        tr.innerHTML = `
            <td>
                <select class="form-select form-select-solid create-line-product" name="products[${idx}][products_id]" style="padding:7px">
                    ${productOptionsHtml(productId)}
                </select>
            </td>
            <td style="white-space:nowrap">
                <input type="number" step="any" min="0.0001" class="form-control qty-field create-line-qty" name="products[${idx}][qty]" value="${qty || 1}" placeholder="0" style="width:80px;display:inline-block">
                <select class="form-select form-select-solid d-inline-block create-line-unit" name="products[${idx}][unit]" style="width:110px;display:inline-block">
                    ${unitOptionsHtml(product, defaultUnitId(product))}
                </select>
            </td>
            <td>
                <input type="number" step="any" class="form-control unit_price-field no-spin create-line-price" name="products[${idx}][unit_price]" value="${money(price || 0)}" placeholder="0.0" style="width:100px;-moz-appearance:textfield">
            </td>
            <td>
                <input type="number" step="any" readonly class="form-control total_before_vat-field" name="products[${idx}][total_before_vat]" placeholder="0.00" style="width:107px">
            </td>
            <td class="d-flex justify-content-center">
                <div class="form-check">
                    <input type="checkbox" class="form-check-input my-2 create-line-inclusive" name="products[${idx}][inclusive]" style="border:1px solid #9f9f9f">
                </div>
            </td>
            <td>
                <select class="form-select form-select-solid create-line-tax" name="products[${idx}][tax_vat]" style="width:200px">
                    ${taxOptionsHtml(product && product.tax_amount != null ? product.tax_amount : null)}
                </select>
            </td>
            <td>
                <input type="number" step="0.01" readonly class="form-control vat_value-field" name="products[${idx}][vat_value]" placeholder="0.00" style="width:110px">
            </td>
            <td>
                <input type="number" step="any" readonly class="form-control total_after_vat-field" name="products[${idx}][total_after_vat]" placeholder="0.00" style="width:107px">
            </td>
            <td>
                <button type="button" class="btn btn-sm btn-icon btn-light-danger create-line-remove" title="${esc(I18N.remove)}">
                    <i class="ki-outline ki-trash fs-3"></i>
                </button>
            </td>
        `;
        body.appendChild(tr);
        if (window.jQuery) {
            jQuery(tr.querySelector('.create-line-product')).select2({ width: '100%', placeholder: I18N.selectProduct, allowClear: true });
            jQuery(tr.querySelector('.create-line-unit')).select2({ width: '110px', placeholder: I18N.selectUnit, allowClear: true });
            jQuery(tr.querySelector('.create-line-tax')).select2({ width: '200px' });
        }
        bindCreateLineEvents(tr);
        refreshCreateFinancialSummary();
    }

    async function loadCompanies() {
        const payload = await api(BOOT.routes.companies);
        state.companies = payload.data || [];
        const create = document.getElementById('create-company');
        if (!create) return;
        create.innerHTML = `<option value=""></option>` + state.companies.map((c) =>
            `<option value="${c.id}">${esc(companyName(c))}</option>`
        ).join('');
        if (window.jQuery) {
            jQuery(create).select2({ width: '60%', placeholder: I18N.selectCompany, allowClear: true });
        }
    }

    async function loadEstablishments(companyId) {
        const select = document.getElementById('create-establishment');
        if (!select) return;
        select.innerHTML = '';
        if (!companyId) {
            if (window.jQuery) jQuery(select).val(null).trigger('change');
            return;
        }
        const url = BOOT.routes.establishments + '?franchise_company_id=' + encodeURIComponent(companyId);
        const payload = await api(url);
        const rows = payload.data || [];
        select.innerHTML = `<option value=""></option>` + rows.map((e) => {
            const label = establishmentName(e) + (e.code ? ` (${e.code})` : '');
            return `<option value="${e.id}">${esc(label)}</option>`;
        }).join('');
        if (window.jQuery) {
            jQuery(select).select2({ width: '60%', placeholder: I18N.selectEstablishment, allowClear: true });
        }
    }

    async function loadProducts() {
        const payload = await api(BOOT.routes.products);
        state.products = payload.data || [];
    }

    function collectCreatePayload(submit) {
        const companyId = BOOT.is_franchisee
            ? BOOT.franchise_id
            : Number(document.getElementById('create-company')?.value || 0);
        const establishmentId = Number(document.getElementById('create-establishment')?.value || 0);
        const notes = document.getElementById('create-notes')?.value || null;
        const lines = [];
        document.querySelectorAll('#create-lines-body tr').forEach((tr) => {
            const productId = Number(tr.querySelector('.create-line-product')?.value || 0);
            const qty = Number(tr.querySelector('.create-line-qty')?.value || 0);
            const unitCost = Number(tr.querySelector('.create-line-price')?.value || 0);
            const unitSel = tr.querySelector('.create-line-unit');
            const unitId = Number(unitSel?.value || 0);
            const unitName = unitSel?.selectedOptions?.[0]?.textContent?.trim() || null;
            const taxRate = Number(tr.querySelector('.create-line-tax')?.value || 0);
            const inclusive = !!tr.querySelector('.create-line-inclusive')?.checked;
            if (productId > 0 && qty > 0) {
                lines.push({
                    product_id: productId,
                    unit_id: unitId > 0 ? unitId : null,
                    unit_name: unitName,
                    requested_qty: qty,
                    unit_cost: isFinite(unitCost) ? unitCost : 0,
                    tax_rate: isFinite(taxRate) ? taxRate : 0,
                    tax_inclusive: inclusive,
                });
            }
        });
        if (!companyId || !establishmentId) throw new Error(I18N.selectEstablishment);
        if (!lines.length) throw new Error(I18N.lineRequired);
        return {
            franchise_company_id: companyId,
            establishment_id: establishmentId,
            notes,
            lines,
            submit: !!submit,
        };
    }

    function setBusy(busy) {
        ['create-save-draft', 'create-save-submit'].forEach((id) => {
            const btn = document.getElementById(id);
            if (!btn) return;
            btn.disabled = !!busy;
            btn.querySelector('.indicator-label')?.classList.toggle('d-none', !!busy);
            btn.querySelector('.indicator-progress')?.classList.toggle('d-none', !busy);
        });
    }

    async function createOrder(submit) {
        setBusy(true);
        try {
            const payload = collectCreatePayload(submit);
            const res = await api(BOOT.routes.store, { method: 'POST', json: payload, idempotent: true });
            toast(res.message || 'OK', 'success');
            const redirect = res.redirect || (res.data && res.data.id ? (BOOT.routes.show + '/' + res.data.id) : BOOT.routes.index);
            window.location.href = redirect;
        } catch (e) {
            toast(e.message || I18N.actionFailed, 'error');
            setBusy(false);
        }
    }

    document.getElementById('create-add-line')?.addEventListener('click', (e) => {
        e.preventDefault();
        addCreateLine();
    });
    document.getElementById('create-lines-body')?.addEventListener('click', (e) => {
        if (e.target.closest('.create-line-remove')) {
            e.target.closest('tr')?.remove();
            refreshCreateFinancialSummary();
        }
    });
    document.getElementById('create-company')?.addEventListener('change', (e) => loadEstablishments(e.target.value));
    if (window.jQuery) {
        jQuery('#create-company').on('change', function () { loadEstablishments(this.value); });
    }
    document.getElementById('create-save-draft')?.addEventListener('click', () => createOrder(false));
    document.getElementById('create-save-submit')?.addEventListener('click', () => createOrder(true));

    (async function init() {
        try {
            await loadProducts();
            if (BOOT.is_franchisee) {
                await loadEstablishments(BOOT.franchise_id);
            } else {
                await loadCompanies();
            }
        } catch (e) {}
        addCreateLine();
        if (window.bootstrap && bootstrap.Tooltip) {
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
                bootstrap.Tooltip.getOrCreateInstance(el);
            });
        }
    })();
})();
</script>
@endsection
