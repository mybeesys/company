<script>
(function ($) {
    const FEE_I18N = {
        previewPct: @json(__('franchise::lang.contract_fee_preview_percentage')),
        previewFixed: @json(__('franchise::lang.contract_fee_preview_fixed')),
        previewMin: @json(__('franchise::lang.contract_fee_preview_minimum')),
        previewTiered: @json(__('franchise::lang.contract_fee_preview_tiered')),
        tierMin: @json(__('franchise::lang.contract_fee_tier_min')),
        tierMax: @json(__('franchise::lang.contract_fee_tier_max')),
        tierRate: @json(__('franchise::lang.contract_fee_tier_rate')),
    };

    const idPrefix = @json($idPrefix ?? '');
    const initialFees = @json($initialFees ?? []);
    const mode = @json($mode ?? 'create');

    function syncFeeMethodPills($box) {
        const method = $box.find('.contract-fee-method').val();
        $box.find('.fee-method-pill').removeClass('is-active');
        $box.find('.fee-method-pill[data-method="' + method + '"]').addClass('is-active');
    }

    function syncFeeMethodFields($box) {
        const method = $box.find('.contract-fee-method').val();
        $box.find('.fee-field-percentage').toggleClass('d-none', !(method === 'percentage' || method === 'percentage_with_minimum' || method === 'tiered'));
        $box.find('.fee-field-fixed').toggleClass('d-none', method !== 'fixed');
        $box.find('.fee-field-minimum').toggleClass('d-none', method !== 'percentage_with_minimum');
        $box.find('.fee-field-tiers').toggleClass('d-none', method !== 'tiered');
        syncFeeMethodPills($box);
        updateFeeLivePreview($box);
    }

    function syncFeeEnabled($box) {
        const on = $box.find('.contract-fee-enabled').is(':checked');
        $box.find('.contract-fee-fields').toggleClass('d-none', !on);
        $box.find('.contract-fee-off-hint').toggleClass('d-none', on);
        if (on) syncFeeMethodFields($box);
        updateFeeLivePreview($box);
    }

    function updateFeeLivePreview($box) {
        const $text = $box.find('.fee-live-preview-text');
        if (!$text.length) return;
        if (!$box.find('.contract-fee-enabled').is(':checked')) {
            $text.text('—');
            return;
        }
        const method = $box.find('.contract-fee-method').val();
        const pct = $box.find('.contract-fee-percentage-input').val();
        const fixed = $box.find('[name$="[fixed_amount]"]').val();
        const minimum = $box.find('[name$="[minimum_amount]"]').val();
        let msg = '—';
        if (method === 'percentage') {
            msg = FEE_I18N.previewPct.replace(':value', pct || '0');
        } else if (method === 'fixed') {
            msg = FEE_I18N.previewFixed.replace(':value', fixed || '0');
        } else if (method === 'percentage_with_minimum') {
            msg = FEE_I18N.previewMin.replace(':value', pct || '0').replace(':min', minimum || '0');
        } else if (method === 'tiered') {
            let tiers = [];
            try { tiers = JSON.parse($box.find('.fee-tiers-json').val() || '[]'); } catch (e) { tiers = []; }
            msg = FEE_I18N.previewTiered.replace(':count', Array.isArray(tiers) ? tiers.length : 0);
        }
        $text.text(msg);
    }

    function syncLegacyRealityFromRoyalty(formSelector) {
        const $form = $(formSelector);
        const $royaltyBox = $form.find('.contract-fee-type-box[data-fee-type="royalty"]');
        if (!$royaltyBox.length) return;
        const enabled = $royaltyBox.find('.contract-fee-enabled').is(':checked');
        const method = $royaltyBox.find('.contract-fee-method').val();
        const pct = $royaltyBox.find('[name="fees[royalty][percentage]"]').val();
        if (enabled && (method === 'percentage' || method === 'percentage_with_minimum') && pct !== '') {
            $form.find('[name="reality_fees"]').val(pct);
        } else if (!$form.find('[name="reality_fees"]').val()) {
            $form.find('[name="reality_fees"]').val('0');
        }
    }

    function readTiersFromRows($box) {
        const tiers = [];
        $box.find('.fee-tier-row').each(function () {
            const min = $(this).find('.tier-min').val();
            const max = $(this).find('.tier-max').val();
            const rate = $(this).find('.tier-rate').val();
            if (min === '' && max === '' && rate === '') return;
            tiers.push({
                min: min === '' ? 0 : Number(min),
                max: max === '' ? null : Number(max),
                rate: rate === '' ? 0 : Number(rate),
            });
        });
        $box.find('.fee-tiers-json').val(JSON.stringify(tiers));
        updateFeeLivePreview($box);
    }

    function renderTierRows($box, tiers) {
        const $wrap = $box.find('.fee-tiers-rows');
        $wrap.empty();
        const list = Array.isArray(tiers) && tiers.length ? tiers : [{ min: 0, max: null, rate: 0 }];
        list.forEach(function (t) {
            $wrap.append(
                '<div class="fee-tier-row">' +
                '<input type="number" step="any" class="form-control form-control-solid tier-min" placeholder="' + FEE_I18N.tierMin + '" value="' + (t.min ?? '') + '">' +
                '<input type="number" step="any" class="form-control form-control-solid tier-max" placeholder="' + FEE_I18N.tierMax + '" value="' + (t.max ?? '') + '">' +
                '<input type="number" step="any" class="form-control form-control-solid tier-rate" placeholder="' + FEE_I18N.tierRate + '" value="' + (t.rate ?? '') + '">' +
                '<button type="button" class="btn btn-sm btn-light-danger fee-tier-remove"><i class="ki-outline ki-trash fs-5"></i></button>' +
                '</div>'
            );
        });
        readTiersFromRows($box);
    }

    function fillContractFees(prefix, fees) {
        ['royalty', 'marketing'].forEach(function (type) {
            const cfg = (fees && fees[type]) ? fees[type] : {};
            const $box = $('#' + prefix + 'fee_' + type + '_box');
            if (!$box.length) return;
            const enabled = !!cfg.enabled;
            $box.find('.contract-fee-enabled').prop('checked', enabled);
            $box.find('.contract-fee-method').val(cfg.calc_method || 'percentage');
            const $scope = $box.find('[name="fees[' + type + '][scope]"]');
            $scope.val(cfg.scope || 'per_establishment');
            if (window.MyBeeFranchiseSelect2) window.MyBeeFranchiseSelect2.init($scope[0]);
            if ($scope.hasClass('select2-hidden-accessible')) $scope.trigger('change.select2');
            $box.find('[name="fees[' + type + '][percentage]"]').val(cfg.percentage != null ? cfg.percentage : '');
            $box.find('[name="fees[' + type + '][fixed_amount]"]').val(cfg.fixed_amount != null ? cfg.fixed_amount : '');
            $box.find('[name="fees[' + type + '][minimum_amount]"]').val(cfg.minimum_amount != null ? cfg.minimum_amount : '');
            const overrides = cfg.sales_basis_overrides || {};
            const salesBasis = overrides.sales_basis || cfg.sales_basis || '';
            const $basis = $box.find('[name="fees[' + type + '][sales_basis]"]');
            $basis.val(salesBasis);
            if (window.MyBeeFranchiseSelect2) window.MyBeeFranchiseSelect2.init($basis[0]);
            if ($basis.hasClass('select2-hidden-accessible')) $basis.trigger('change.select2');
            const excluded = overrides.excluded_product_ids || [];
            const excludedVal = Array.isArray(excluded)
                ? excluded.join(',')
                : (cfg.excluded_product_ids || '');
            $box.find('[name="fees[' + type + '][excluded_product_ids]"]').val(excludedVal);
            renderTierRows($box, cfg.tiers || []);
            syncFeeEnabled($box);
        });
    }

    function prepareSubmit(formSelector) {
        $(formSelector).find('.contract-fee-type-box').each(function () {
            readTiersFromRows($(this));
        });
        syncLegacyRealityFromRoyalty(formSelector);
    }

    window.FranchiseContractFees = {
        fill: fillContractFees,
        prepareSubmit: prepareSubmit,
        syncEnabled: syncFeeEnabled,
    };

    $(document).on('change', '.contract-fee-enabled', function () {
        syncFeeEnabled($(this).closest('.contract-fee-type-box'));
        syncLegacyRealityFromRoyalty($(this).closest('form'));
    });
    $(document).on('change', '.contract-fee-method', function () {
        syncFeeMethodFields($(this).closest('.contract-fee-type-box'));
        syncLegacyRealityFromRoyalty($(this).closest('form'));
    });
    $(document).on('click', '.fee-method-pill', function () {
        const $box = $(this).closest('.contract-fee-type-box');
        $box.find('.contract-fee-method').val($(this).data('method')).trigger('change');
    });
    $(document).on('input', '.contract-fee-percentage-input, [name$="[fixed_amount]"], [name$="[minimum_amount]"]', function () {
        const $box = $(this).closest('.contract-fee-type-box');
        updateFeeLivePreview($box);
        syncLegacyRealityFromRoyalty($(this).closest('form'));
    });
    $(document).on('click', '.fee-tier-add', function () {
        const $box = $(this).closest('.contract-fee-type-box');
        $box.find('.fee-tiers-rows').append(
            '<div class="fee-tier-row">' +
            '<input type="number" step="any" class="form-control form-control-solid tier-min" placeholder="' + FEE_I18N.tierMin + '">' +
            '<input type="number" step="any" class="form-control form-control-solid tier-max" placeholder="' + FEE_I18N.tierMax + '">' +
            '<input type="number" step="any" class="form-control form-control-solid tier-rate" placeholder="' + FEE_I18N.tierRate + '">' +
            '<button type="button" class="btn btn-sm btn-light-danger fee-tier-remove"><i class="ki-outline ki-trash fs-5"></i></button>' +
            '</div>'
        );
    });
    $(document).on('click', '.fee-tier-remove', function () {
        const $box = $(this).closest('.contract-fee-type-box');
        $(this).closest('.fee-tier-row').remove();
        if (!$box.find('.fee-tier-row').length) renderTierRows($box, []);
        else readTiersFromRows($box);
    });
    $(document).on('input', '.tier-min, .tier-max, .tier-rate', function () {
        readTiersFromRows($(this).closest('.contract-fee-type-box'));
    });

    $(function () {
        if (mode === 'edit') {
            fillContractFees(idPrefix, initialFees || {});
        } else if (initialFees && Object.keys(initialFees).length) {
            fillContractFees(idPrefix, initialFees);
        } else {
            fillContractFees(idPrefix, {
                royalty: { enabled: true, calc_method: 'percentage', percentage: '', scope: 'per_establishment' },
                marketing: { enabled: false, calc_method: 'percentage', scope: 'per_establishment' },
            });
        }
        $('.contract-fee-type-box').each(function () {
            syncFeeEnabled($(this));
            if (window.MyBeeFranchiseSelect2) window.MyBeeFranchiseSelect2.initAll(this);
        });
        syncLegacyRealityFromRoyalty('#franchise_contract_form');
    });
})(jQuery);
</script>
