@once
<script>
window.MyBeeFranchiseSelect2 = window.MyBeeFranchiseSelect2 || (function () {
    const dir = (document.documentElement.getAttribute('dir') === 'rtl' || document.documentElement.lang === 'ar')
        ? 'rtl' : 'ltr';

    function jq() { return window.jQuery; }

    function init(el, extra) {
        const $ = jq();
        if (!$ || !$.fn.select2 || !el || el.tagName !== 'SELECT') return;
        if (el.classList.contains('contract-fee-method') || el.classList.contains('d-none')) return;
        if (el.getAttribute('data-control') === 'select2' && !extra?.forceMetronic) return;
        const $el = $(el);
        const allowClear = extra && extra.allowClear != null
            ? extra.allowClear
            : !!el.querySelector('option[value=""]');
        const parent = $el.closest('.fv-modal-card, .modal-content, .modal, .swal2-container');
        const opts = Object.assign({
            width: '100%',
            dir: dir,
            allowClear: allowClear,
            minimumResultsForSearch: extra && extra.minimumResultsForSearch != null
                ? extra.minimumResultsForSearch
                : 6,
            placeholder: (extra && extra.placeholder)
                || el.getAttribute('data-placeholder')
                || ($el.find('option[value=""]').first().text() || undefined),
            dropdownCssClass: 'franchise-select2-dropdown',
            dropdownParent: parent.length ? parent : $(document.body),
        }, extra || {});
        delete opts.force;
        delete opts.forceMetronic;
        if ($el.hasClass('select2-hidden-accessible')) {
            if (!(extra && extra.force)) return;
            $el.select2('destroy');
        }
        $el.select2(opts);
    }

    function refresh(el, extra) {
        init(el, Object.assign({}, extra || {}, { force: true }));
    }

    function initAll(root) {
        (root || document).querySelectorAll('select.js-franchise-select2').forEach(function (el) {
            init(el);
        });
    }

    function setValue(el, value) {
        if (!el) return;
        const $ = jq();
        if ($ && $(el).hasClass('select2-hidden-accessible')) {
            $(el).val(value == null ? '' : String(value)).trigger('change.select2');
        } else {
            el.value = value == null ? '' : String(value);
        }
    }

    function boot() { initAll(document); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();

    return { init: init, refresh: refresh, initAll: initAll, setValue: setValue };
})();
</script>
@endonce
