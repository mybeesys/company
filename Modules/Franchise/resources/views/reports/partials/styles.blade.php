<style>
    .franchise-report-page {
        --fr-brand: var(--bs-primary, #e9b71f);
        --fr-line: #ece7d8;
        --fr-ink: #1e2129;
        --fr-muted: #7e8299;
        --fr-soft: #fbf8ef;
    }
    .franchise-report-page .fr-banner {
        border: 1px solid var(--fr-line);
        border-radius: 1.15rem;
        padding: 1.25rem 1.45rem;
        background:
            radial-gradient(900px 220px at 100% -30%, color-mix(in srgb, var(--fr-brand) 18%, transparent), transparent 58%),
            linear-gradient(160deg, #fff 0%, var(--fr-soft) 100%);
        margin-bottom: 1.15rem;
    }
    .franchise-report-page .fr-filters,
    .franchise-report-page .fr-panel {
        border: 1px solid var(--fr-line);
        border-radius: 1.1rem;
        background: #fff;
        padding: 1.1rem 1.25rem;
        margin-bottom: 1.15rem;
        box-shadow: 0 8px 22px rgba(30, 33, 41, 0.035);
    }
    .franchise-report-page .fr-kpi {
        border: 1px solid var(--fr-line);
        border-radius: 1rem;
        background: #fff;
        padding: 1rem 1.1rem;
        height: 100%;
    }
    .franchise-report-page .fr-kpi .lbl {
        color: var(--fr-muted);
        font-size: .82rem;
        font-weight: 700;
        margin-bottom: .35rem;
    }
    .franchise-report-page .fr-kpi .val {
        color: var(--fr-ink);
        font-size: 1.2rem;
        font-weight: 800;
    }
    .franchise-report-page .fr-note {
        border: 1px dashed color-mix(in srgb, var(--fr-brand) 35%, #e4decb);
        background: var(--fr-soft);
        border-radius: .85rem;
        padding: .75rem 1rem;
        font-size: .9rem;
        font-weight: 600;
        color: var(--fr-ink);
        margin-bottom: .65rem;
    }
    .franchise-report-page .table thead th {
        background: var(--fr-soft);
        white-space: nowrap;
        font-weight: 800;
    }
    .franchise-report-page .table tfoot td {
        background: #f8f5ea;
        font-weight: 800;
    }
    .franchise-report-page .num { text-align: end; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .franchise-report-page .is-neg { color: #b42318; }
    .franchise-report-page .is-pos { color: #027a48; }
    .fr-print-header { display: none; }
    @media print {
        .no-print, .app-sidebar, .app-header, .app-footer { display: none !important; }
        .fr-print-header { display: block; }
        .franchise-report-page .fr-banner,
        .franchise-report-page .fr-filters { display: none !important; }
        .franchise-report-page .fr-panel { box-shadow: none; border: 0; padding: 0; }
    }
</style>
