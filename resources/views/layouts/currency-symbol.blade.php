<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/emran-alhaddad/Saudi-Riyal-Font@v1.1.1/index.css">
<style>
    .currency-symbol,
    .sar-currency {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 0.78em;
        height: 0.9em;
        margin-inline: 0.14em;
        vertical-align: -0.08em;
        line-height: 1;
        color: inherit;
        font-family: 'saudi_riyal', 'Tajawal', 'Cairo', 'Segoe UI Symbol', sans-serif;
        font-variant-numeric: tabular-nums;
    }

    .currency-symbol svg,
    .sar-symbol-svg {
        width: 100%;
        height: 100%;
        display: block;
        fill: currentColor;
    }

    .currency-symbol svg path,
    .sar-symbol-svg path {
        fill: currentColor;
    }

    .sar-amount {
        display: inline-flex;
        align-items: center;
        direction: ltr;
        white-space: nowrap;
        gap: 0.28em;
        line-height: 1;
    }
</style>
<script>
    window.__beeCurrencySymbolSvg = @json(\App\Helpers\CurrencyHelper::symbolSvg());
</script>
<script src="/assets/js/currency-symbol.js?v=20261230"></script>
