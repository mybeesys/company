<script>
(function () {
    const IS_GRANTOR = @json((bool) ($isGrantor ?? true));
    const IS_RTL = @json(app()->getLocale() === 'ar');
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const ROUTES = {
        index: @json(route('franchise.fees.index')),
        calculate: @json(route('franchise.fees.calculate')),
        contractEdit: (id) => @json(url('/franchise/contracts')).replace(/\/?$/, '/') + id + '/edit',
        submit: (id) => @json(url('/franchise/fees/accruals')).replace(/\/?$/, '/') + id + '/submit',
        approve: (id) => @json(url('/franchise/fees/accruals')).replace(/\/?$/, '/') + id + '/approve',
        cancel: (id) => @json(url('/franchise/fees/accruals')).replace(/\/?$/, '/') + id + '/cancel',
        adjust: (id) => @json(url('/franchise/fees/accruals')).replace(/\/?$/, '/') + id + '/adjust',
        show: (id) => @json(url('/franchise/fees/accruals')).replace(/\/?$/, '/') + id,
    };
    const I18N = {
        loading: @json(__('franchise::lang.fees_loading')),
        empty: @json(__('franchise::lang.fees_empty')),
        rulesEmpty: @json(__('franchise::lang.fees_rules_empty')),
        loadFailed: @json(__('franchise::lang.fees_load_failed')),
        royalty: @json(__('franchise::lang.fee_type_royalty')),
        marketing: @json(__('franchise::lang.fee_type_marketing')),
        active: @json(__('franchise::lang.fees_active')),
        inactive: @json(__('franchise::lang.fees_inactive')),
        aggregate: @json(__('franchise::lang.fees_aggregate_branch')),
        openContract: @json(__('franchise::lang.fees_open_contract')),
        submit: @json(__('franchise::lang.fees_submit')),
        approve: @json(__('franchise::lang.fees_approve')),
        cancel: @json(__('franchise::lang.fees_cancel_accrual')),
        adjust: @json(__('franchise::lang.fees_adjust')),
        drill: @json(__('franchise::lang.fees_drilldown')),
        noSales: @json(__('franchise::lang.fees_no_sales_lines')),
        calcResult: @json(__('franchise::lang.fees_calculate_result')),
        countItems: @json(__('franchise::lang.fees_count_items')),
        summaryReference: @json(__('franchise::lang.fees_summary_reference')),
        summaryCompany: @json(__('franchise::lang.fees_summary_company')),
        summaryPeriod: @json(__('franchise::lang.fees_summary_period')),
        summaryBasis: @json(__('franchise::lang.fees_summary_basis')),
        feeAmount: @json(__('franchise::lang.fees_fee_amount')),
        adjTotal: @json(__('franchise::lang.fees_adjustment_total')),
        netAmount: @json(__('franchise::lang.fees_net_amount')),
        feeType: @json(__('franchise::lang.fee_type')),
        calcMethod: @json(__('franchise::lang.contract_fee_calc_method')),
        percentage: @json(__('franchise::lang.contract_fee_percentage')),
        fixedAmount: @json(__('franchise::lang.contract_fee_fixed_amount')),
        minimumAmount: @json(__('franchise::lang.contract_fee_minimum_amount')),
        scope: @json(__('franchise::lang.contract_fee_scope')),
        effectiveFrom: @json(__('franchise::lang.fees_effective_from')),
        effectiveTo: @json(__('franchise::lang.fees_effective_to')),
        contractId: @json(__('franchise::lang.fees_contract_id')),
        methods: {
            percentage: @json(__('franchise::lang.fee_method_percentage')),
            fixed: @json(__('franchise::lang.fee_method_fixed')),
            percentage_with_minimum: @json(__('franchise::lang.fee_method_percentage_with_minimum')),
            tiered: @json(__('franchise::lang.fee_method_tiered')),
        },
        scopes: {
            per_establishment: @json(__('franchise::lang.fee_scope_per_establishment')),
            franchisee_aggregate: @json(__('franchise::lang.fee_scope_franchisee_aggregate')),
        },
        statuses: {
            calculated: @json(__('franchise::lang.fees_status_calculated')),
            pending_review: @json(__('franchise::lang.fees_status_pending_review')),
            approved: @json(__('franchise::lang.fees_status_approved')),
            invoiced: @json(__('franchise::lang.fees_status_invoiced')),
            paid: @json(__('franchise::lang.fees_status_paid')),
            cancelled: @json(__('franchise::lang.fees_status_cancelled')),
        },
        exclusions: {
            franchise_supply: @json(__('franchise::lang.fees_exclusion_franchise_supply')),
            excluded_products: @json(__('franchise::lang.fees_exclusion_excluded_products')),
            cancelled: @json(__('franchise::lang.fees_exclusion_cancelled')),
            tips: @json(__('franchise::lang.fees_exclusion_tips')),
            shipping: @json(__('franchise::lang.fees_exclusion_shipping')),
            service_fees: @json(__('franchise::lang.fees_exclusion_service_fees')),
            other: @json(__('franchise::lang.fees_exclusion_other')),
        },
        error: @json(__('franchise::lang.error') ?? 'Error'),
    };

    function idempotencyKey(prefix) {
        if (window.crypto && crypto.randomUUID) return prefix + '-' + crypto.randomUUID();
        return prefix + '-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    }

    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    function money(v) {
        const n = Number(v ?? 0);
        return Number.isFinite(n) ? n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '—';
    }

    function companyName(row) {
        if (!row) return '—';
        return IS_RTL ? (row.name_ar || row.name_en || ('#' + row.id)) : (row.name_en || row.name_ar || ('#' + row.id));
    }

    function branchName(row, establishmentId) {
        if (!establishmentId || Number(establishmentId) === 0) return I18N.aggregate;
        if (!row) return '#' + establishmentId;
        return IS_RTL ? (row.name || row.name_en || ('#' + establishmentId)) : (row.name_en || row.name || ('#' + establishmentId));
    }

    function feeTypeLabel(t) {
        return t === 'marketing' ? I18N.marketing : I18N.royalty;
    }

    function statusBadge(status) {
        const label = I18N.statuses[status] || status || '—';
        return '<span class="badge badge-ff-' + esc(status) + '">' + esc(label) + '</span>';
    }

    function apiError(err, fallback) {
        return err?.responseJSON?.message
            || (err?.responseJSON?.errors ? Object.values(err.responseJSON.errors).flat().join('\n') : null)
            || fallback
            || I18N.loadFailed;
    }

    function filters() {
        const params = new URLSearchParams();
        params.set('ajax', '1');
        const company = document.getElementById('ff_filter_company')?.value;
        const type = document.getElementById('ff_filter_type')?.value;
        const status = document.getElementById('ff_filter_status')?.value;
        if (company) params.set('franchise_company_id', company);
        if (type) params.set('fee_type', type);
        if (status) params.set('status', status);
        params.set('per_page', '50');
        return params.toString();
    }

    function loadBoard() {
        const rulesBody = document.getElementById('ff_rules_body');
        const accrualsBody = document.getElementById('ff_accruals_body');
        if (rulesBody) rulesBody.innerHTML = '<tr><td colspan="9" class="text-muted">' + esc(I18N.loading) + '</td></tr>';
        if (accrualsBody) accrualsBody.innerHTML = '<tr><td colspan="11" class="text-muted">' + esc(I18N.loading) + '</td></tr>';

        fetch(ROUTES.index + '?' + filters(), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function (payload) {
                renderRules(payload.rules || []);
                renderAccruals((payload.accruals && payload.accruals.data) ? payload.accruals.data : []);
            })
            .catch(function () {
                if (rulesBody) rulesBody.innerHTML = '<tr><td colspan="9" class="text-danger">' + esc(I18N.loadFailed) + '</td></tr>';
                if (accrualsBody) accrualsBody.innerHTML = '<tr><td colspan="11" class="text-danger">' + esc(I18N.loadFailed) + '</td></tr>';
            });
    }

    function renderRules(rules) {
        const body = document.getElementById('ff_rules_body');
        if (!body) return;
        const rulesColspan = IS_GRANTOR ? 9 : 7;
        if (!rules.length) {
            body.innerHTML = '<tr><td colspan="' + rulesColspan + '" class="text-muted">' + esc(I18N.rulesEmpty) + '</td></tr>';
            return;
        }
        body.innerHTML = rules.map(function (r) {
            const method = I18N.methods[r.calc_method] || r.calc_method;
            const scope = I18N.scopes[r.scope] || r.scope;
            const rate = r.calc_method === 'fixed'
                ? money(r.fixed_amount)
                : ((r.percentage != null ? r.percentage : '—') + '%');
            const contractId = r.contract_id || (r.contract && r.contract.id) || null;
            const contractCell = contractId ? ('#' + contractId) : '—';
            const openBtn = (IS_GRANTOR && contractId)
                ? '<a class="btn btn-sm btn-light-warning" href="' + esc(ROUTES.contractEdit(contractId)) + '">' + esc(I18N.openContract) + '</a>'
                : '';
            return '<tr>' +
                (IS_GRANTOR ? '<td>' + esc(companyName(r.company)) + '</td>' : '') +
                '<td><code>' + esc(contractCell) + '</code></td>' +
                '<td>' + esc(feeTypeLabel(r.fee_type)) + '<div class="text-muted fs-8">' + esc(rate) + '</div></td>' +
                '<td>' + esc(method) + '</td>' +
                '<td>' + esc(scope) + '</td>' +
                '<td>' + esc((r.effective_from || '').toString().slice(0, 10)) + '</td>' +
                '<td>' + esc((r.effective_to || '—').toString().slice(0, 10)) + '</td>' +
                '<td>' + (r.is_active ? esc(I18N.active) : esc(I18N.inactive)) + '</td>' +
                (IS_GRANTOR ? '<td class="text-end">' + openBtn + '</td>' : '') +
                '</tr>';
        }).join('');
    }

    function renderAccruals(rows) {
        const body = document.getElementById('ff_accruals_body');
        if (!body) return;
        const accrualsColspan = IS_GRANTOR ? 11 : 10;
        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="' + accrualsColspan + '" class="text-muted">' + esc(I18N.empty) + '</td></tr>';
            return;
        }
        body.innerHTML = rows.map(function (o) {
            const period = ((o.period_start || '') + '').slice(0, 10) + ' → ' + ((o.period_end || '') + '').slice(0, 10);
            const actions = actionButtons(o);
            return '<tr>' +
                '<td><code>' + esc(o.reference_no || '') + '</code></td>' +
                '<td>' + esc(feeTypeLabel(o.fee_type)) + '</td>' +
                '<td>' + esc(period) + '</td>' +
                (IS_GRANTOR ? '<td>' + esc(companyName(o.company)) + '</td>' : '') +
                '<td>' + esc(branchName(o.establishment, o.establishment_id)) + '</td>' +
                '<td>' + money(o.sales_basis_amount) + '</td>' +
                '<td>' + money(o.fee_amount) + '</td>' +
                '<td>' + money(o.adjustment_total) + '</td>' +
                '<td class="fw-bold">' + money(o.net_amount) + '</td>' +
                '<td>' + statusBadge(o.status) + '</td>' +
                '<td><div class="d-flex flex-wrap gap-1 justify-content-end">' + actions + '</div></td>' +
                '</tr>';
        }).join('');
    }

    function actionButtons(o) {
        const id = o.id;
        let html = '<button type="button" class="btn btn-sm btn-light ff-drill" data-id="' + id + '">' + esc(I18N.drill) + '</button>';
        if (!IS_GRANTOR) return html;
        if (o.status === 'calculated') {
            html += '<button type="button" class="btn btn-sm btn-light-primary ff-submit" data-id="' + id + '">' + esc(I18N.submit) + '</button>';
            html += '<button type="button" class="btn btn-sm btn-light-danger ff-cancel" data-id="' + id + '">' + esc(I18N.cancel) + '</button>';
        }
        if (o.status === 'pending_review') {
            html += '<button type="button" class="btn btn-sm btn-light-success ff-approve" data-id="' + id + '">' + esc(I18N.approve) + '</button>';
            html += '<button type="button" class="btn btn-sm btn-light-danger ff-cancel" data-id="' + id + '">' + esc(I18N.cancel) + '</button>';
        }
        if (o.status === 'approved' || o.status === 'invoiced' || o.status === 'paid') {
            html += '<button type="button" class="btn btn-sm btn-light-warning ff-adjust" data-id="' + id + '">' + esc(I18N.adjust) + '</button>';
        }
        return html;
    }

    function postJson(url, body, keyPrefix) {
        return $.ajax({
            url: url,
            method: 'POST',
            data: JSON.stringify(body),
            contentType: 'application/json',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF,
                'X-Requested-With': 'XMLHttpRequest',
                'Idempotency-Key': idempotencyKey(keyPrefix),
            },
        });
    }

    function kpi(label, valueHtml) {
        return '<div class="ff-drill-kpi"><div class="k">' + esc(label) + '</div><div class="v">' + valueHtml + '</div></div>';
    }

    function kv(label, value) {
        if (value === null || value === undefined || value === '') return '';
        return '<div class="ff-kv-item"><span class="k">' + esc(label) + '</span><span class="v">' + esc(String(value)) + '</span></div>';
    }

    function exclusionLabel(reason) {
        if (!reason) return '—';
        const key = String(reason);
        if (I18N.exclusions[key]) return I18N.exclusions[key];
        if (key.indexOf('franchise_supply') !== -1) return I18N.exclusions.franchise_supply;
        if (key.indexOf('excluded_product') !== -1) return I18N.exclusions.excluded_products;
        if (key.indexOf('tip') !== -1) return I18N.exclusions.tips;
        if (key.indexOf('shipping') !== -1) return I18N.exclusions.shipping;
        if (key.indexOf('service') !== -1) return I18N.exclusions.service_fees;
        if (key.indexOf('cancel') !== -1) return I18N.exclusions.cancelled;
        return key;
    }

    function dateOnly(v) {
        if (!v) return '—';
        return String(v).slice(0, 10);
    }

    function txnRef(line) {
        return line.ref_no || line.transaction_id || line.id || '—';
    }

    function renderSalesRows(list, excluded) {
        if (!list || !list.length) {
            return '<tr><td colspan="5" class="ff-empty">' + esc(I18N.noSales) + '</td></tr>';
        }
        return list.map(function (line) {
            const cells = [
                '<td><code>' + esc(txnRef(line)) + '</code></td>',
                '<td>' + esc(dateOnly(line.transaction_date)) + '</td>',
                '<td>' + esc(line.transaction_type || '—') + '</td>',
                '<td>' + money(line.amount_before_tax) + '</td>',
            ];
            if (excluded) {
                cells.push('<td>' + esc(exclusionLabel(line.exclusion_reason)) + '</td>');
            } else {
                cells.push('<td>' + money(line.amount_contribution) + '</td>');
            }
            return '<tr>' + cells.join('') + '</tr>';
        }).join('');
    }

    function renderDrilldown(payload) {
        const data = payload.data || {};
        const snap = payload.rule_snapshot || data.rule_snapshot || {};
        const included = payload.drilldown?.included || [];
        const excluded = payload.drilldown?.excluded || [];
        const period = dateOnly(data.period_start) + ' → ' + dateOnly(data.period_end);

        document.getElementById('ff_drill_summary').innerHTML =
            kpi(I18N.summaryReference, '<code>' + esc(data.reference_no || '—') + '</code> · ' + statusBadge(data.status)) +
            kpi(I18N.summaryCompany, esc(companyName(data.company)) + '<div class="text-muted fs-8 fw-semibold mt-1">' + esc(feeTypeLabel(data.fee_type)) + '</div>') +
            kpi(I18N.summaryPeriod, esc(period)) +
            kpi(I18N.netAmount, money(data.net_amount) +
                '<div class="text-muted fs-8 fw-semibold mt-1">' +
                esc(I18N.feeAmount) + ': ' + money(data.fee_amount) +
                ' · ' + esc(I18N.adjTotal) + ': ' + money(data.adjustment_total) +
                '</div>');

        let rateText = '—';
        if (snap.calc_method === 'fixed') {
            rateText = money(snap.fixed_amount);
        } else if (snap.percentage != null) {
            rateText = String(snap.percentage) + '%';
            if (snap.calc_method === 'percentage_with_minimum' && snap.minimum_amount != null) {
                rateText += ' · min ' + money(snap.minimum_amount);
            }
        }

        document.getElementById('ff_drill_rule').innerHTML =
            kv(I18N.feeType, feeTypeLabel(snap.fee_type || data.fee_type)) +
            kv(I18N.calcMethod, I18N.methods[snap.calc_method] || snap.calc_method || '—') +
            kv(I18N.percentage, snap.calc_method === 'fixed' ? null : rateText) +
            kv(I18N.fixedAmount, snap.calc_method === 'fixed' ? rateText : null) +
            kv(I18N.scope, I18N.scopes[snap.scope] || snap.scope || '—') +
            kv(I18N.contractId, snap.rule_id ? ('#' + (data.contract_id || snap.contract_id || '—')) : (data.contract_id ? ('#' + data.contract_id) : null)) +
            kv(I18N.effectiveFrom, dateOnly(snap.effective_from)) +
            kv(I18N.effectiveTo, snap.effective_to ? dateOnly(snap.effective_to) : '—') +
            kv(I18N.summaryBasis, money(data.sales_basis_amount));

        document.getElementById('ff_drill_included_count').textContent = I18N.countItems.replace(':count', String(included.length));
        document.getElementById('ff_drill_excluded_count').textContent = I18N.countItems.replace(':count', String(excluded.length));
        document.getElementById('ff_drill_included').innerHTML = renderSalesRows(included, false);
        document.getElementById('ff_drill_excluded').innerHTML = renderSalesRows(excluded, true);
    }

    document.getElementById('ff_refresh_btn')?.addEventListener('click', loadBoard);
    ['ff_filter_company', 'ff_filter_type', 'ff_filter_status'].forEach(function (id) {
        document.getElementById(id)?.addEventListener('change', loadBoard);
    });

    document.getElementById('ff_calculate_form')?.addEventListener('submit', function (e) {
        e.preventDefault();
        const btn = document.getElementById('ff_calc_btn');
        const result = document.getElementById('ff_calc_result');
        const payload = {
            franchise_company_id: parseInt(document.getElementById('ff_calc_company').value, 10),
            fee_type: document.getElementById('ff_calc_type').value,
            period_start: document.getElementById('ff_calc_start').value,
            period_end: document.getElementById('ff_calc_end').value,
        };
        btn.disabled = true;
        btn.querySelector('.indicator-label')?.classList.add('d-none');
        btn.querySelector('.indicator-progress')?.classList.remove('d-none');
        result.className = 'ff-result';
        result.textContent = '';

        postJson(ROUTES.calculate, payload, 'fee-calculate')
            .done(function (res) {
                const rows = res.data || [];
                const total = rows.reduce(function (sum, r) { return sum + Number(r.net_amount || r.fee_amount || 0); }, 0);
                result.className = 'ff-result is-ok';
                result.textContent = I18N.calcResult
                    .replace(':count', String(rows.length))
                    .replace(':amount', money(total));
                if (document.getElementById('ff_filter_company')) {
                    if (window.MyBeeFranchiseSelect2) {
                        window.MyBeeFranchiseSelect2.setValue(document.getElementById('ff_filter_company'), payload.franchise_company_id);
                    } else {
                        document.getElementById('ff_filter_company').value = String(payload.franchise_company_id);
                    }
                }
                if (document.getElementById('ff_filter_type')) {
                    document.getElementById('ff_filter_type').value = payload.fee_type;
                }
                loadBoard();
            })
            .fail(function (err) {
                result.className = 'ff-result is-err';
                result.textContent = apiError(err);
            })
            .always(function () {
                btn.disabled = false;
                btn.querySelector('.indicator-label')?.classList.remove('d-none');
                btn.querySelector('.indicator-progress')?.classList.add('d-none');
            });
    });

    document.getElementById('ff_accruals_body')?.addEventListener('click', function (e) {
        const submitBtn = e.target.closest('.ff-submit');
        const approveBtn = e.target.closest('.ff-approve');
        const cancelBtn = e.target.closest('.ff-cancel');
        const adjustBtn = e.target.closest('.ff-adjust');
        const drillBtn = e.target.closest('.ff-drill');

        if (submitBtn) {
            const id = submitBtn.getAttribute('data-id');
            submitBtn.disabled = true;
            postJson(ROUTES.submit(id), {}, 'fee-submit-' + id)
                .done(loadBoard)
                .fail(function (err) { Swal.fire(I18N.error, apiError(err), 'error'); })
                .always(function () { submitBtn.disabled = false; });
            return;
        }
        if (approveBtn) {
            const id = approveBtn.getAttribute('data-id');
            approveBtn.disabled = true;
            postJson(ROUTES.approve(id), {}, 'fee-approve-' + id)
                .done(loadBoard)
                .fail(function (err) { Swal.fire(I18N.error, apiError(err), 'error'); })
                .always(function () { approveBtn.disabled = false; });
            return;
        }
        if (cancelBtn) {
            const id = cancelBtn.getAttribute('data-id');
            cancelBtn.disabled = true;
            postJson(ROUTES.cancel(id), { reason: 'cancelled_from_fees_ui' }, 'fee-cancel-' + id)
                .done(loadBoard)
                .fail(function (err) { Swal.fire(I18N.error, apiError(err), 'error'); })
                .always(function () { cancelBtn.disabled = false; });
            return;
        }
        if (adjustBtn) {
            document.getElementById('ff_adjust_accrual_id').value = adjustBtn.getAttribute('data-id');
            document.getElementById('ff_adjust_amount').value = '';
            document.getElementById('ff_adjust_reason').value = '';
            document.getElementById('ff_adjust_type').value = 'credit_note';
            $('#ff_adjust_modal').modal('show');
            return;
        }
        if (drillBtn) {
            const id = drillBtn.getAttribute('data-id');
            fetch(ROUTES.show(id), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then(function (r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                })
                .then(function (payload) {
                    renderDrilldown(payload);
                    $('#ff_drill_modal').modal('show');
                })
                .catch(function () {
                    Swal.fire(I18N.error, I18N.loadFailed, 'error');
                });
        }
    });

    document.getElementById('ff_adjust_form')?.addEventListener('submit', function (e) {
        e.preventDefault();
        const id = document.getElementById('ff_adjust_accrual_id').value;
        const payload = {
            adjustment_type: document.getElementById('ff_adjust_type').value,
            amount: document.getElementById('ff_adjust_amount').value,
            reason: document.getElementById('ff_adjust_reason').value,
        };
        postJson(ROUTES.adjust(id), payload, 'fee-adjust-' + id)
            .done(function () {
                $('#ff_adjust_modal').modal('hide');
                loadBoard();
            })
            .fail(function (err) {
                Swal.fire(I18N.error, apiError(err), 'error');
            });
    });

    // Default period = current month
    (function setDefaultPeriod() {
        const now = new Date();
        const start = new Date(now.getFullYear(), now.getMonth(), 1);
        const end = new Date(now.getFullYear(), now.getMonth() + 1, 0);
        const fmt = function (d) {
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        };
        const s = document.getElementById('ff_calc_start');
        const e = document.getElementById('ff_calc_end');
        if (s && !s.value) s.value = fmt(start);
        if (e && !e.value) e.value = fmt(end);
    })();

    if (window.MyBeeFranchiseSelect2) window.MyBeeFranchiseSelect2.initAll();

    loadBoard();
})();
</script>
