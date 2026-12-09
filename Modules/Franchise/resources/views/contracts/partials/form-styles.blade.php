<style>
    .franchise-contract-form {
        --fc-brand: var(--bs-primary, #e9b71f);
        --fc-brand-ink: var(--bs-primary-inverse, #1e2129);
        --fc-brand-soft: var(--bs-primary-light, #fdf6e3);
        --fc-brand-active: var(--bs-primary-active, #d1a41b);
        --fc-line: #ece7d8;
        --fc-ink: #1e2129;
        --fc-muted: #7e8299;
        --fc-soft: #fbf8ef;
    }
    .franchise-contract-form .fcf-hero {
        border: 1px solid var(--fc-line);
        border-radius: 1.2rem;
        padding: 1.45rem 1.6rem;
        background:
            radial-gradient(900px 220px at 100% -30%, color-mix(in srgb, var(--fc-brand) 20%, transparent), transparent 58%),
            linear-gradient(160deg, #fff 0%, var(--fc-soft) 100%);
        margin-bottom: 1.5rem;
        box-shadow: 0 12px 28px rgba(30, 33, 41, 0.045);
    }
    .franchise-contract-form .fcf-section {
        border: 1px solid var(--fc-line);
        border-radius: 1.15rem;
        background: #fff;
        padding: 1.4rem 1.55rem;
        margin-bottom: 1.25rem;
        box-shadow: 0 8px 22px rgba(30, 33, 41, 0.035);
        position: relative;
    }
    .franchise-contract-form .fcf-section::before {
        content: "";
        position: absolute;
        inset-inline-start: 0;
        top: 1rem;
        bottom: 1rem;
        width: 4px;
        border-radius: 999px;
        background: var(--fc-brand);
    }
    .franchise-contract-form .fcf-section-title {
        font-size: 1.08rem;
        font-weight: 800;
        color: var(--fc-ink);
        margin-bottom: .3rem;
    }
    .franchise-contract-form .fcf-section-hint {
        color: var(--fc-muted);
        font-size: .9rem;
        margin-bottom: 1.2rem;
    }
    .franchise-contract-form .fcf-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .75rem;
        justify-content: flex-end;
        padding: 1rem 0 2rem;
    }
    .contract-fee-type-box {
        border: 1px solid var(--fc-line);
        border-radius: 1.1rem;
        padding: 1.25rem 1.35rem;
        background: linear-gradient(160deg, #fff 0%, var(--fc-soft) 140%);
        margin-bottom: 1rem;
    }
    .contract-fee-type-box.fee-tone-primary,
    .contract-fee-type-box.fee-tone-info {
        border-color: color-mix(in srgb, var(--fc-brand) 32%, transparent);
    }
    .fee-type-icon {
        width: 2.65rem;
        height: 2.65rem;
        border-radius: .85rem;
        display: grid;
        place-items: center;
        background: var(--fc-brand-soft);
        color: var(--fc-brand-ink);
    }
    .fee-tone-info .fee-type-icon {
        background: #fff4d6;
        color: #8a6a10;
    }
    .fee-method-pills { display: flex; flex-wrap: wrap; gap: .5rem; }
    .fee-method-pill {
        border: 1px solid #e4decb;
        background: #fff;
        color: #5e6278;
        border-radius: 999px;
        padding: .45rem .9rem;
        font-size: .86rem;
        font-weight: 700;
    }
    .fee-method-pill:hover {
        border-color: color-mix(in srgb, var(--fc-brand) 45%, #e4decb);
        color: var(--fc-ink);
    }
    .fee-method-pill.is-active,
    .fee-tone-info .fee-method-pill.is-active {
        background: var(--fc-brand);
        border-color: var(--fc-brand);
        color: var(--fc-brand-ink);
        box-shadow: 0 8px 16px color-mix(in srgb, var(--fc-brand) 28%, transparent);
    }
    .fee-live-preview {
        border: 1px dashed color-mix(in srgb, var(--fc-brand) 35%, #e4decb);
        border-radius: .85rem;
        background: var(--fc-brand-soft);
        padding: .75rem 1rem;
        display: flex;
        flex-wrap: wrap;
        gap: .5rem 1rem;
        align-items: center;
    }
    .fee-live-preview-label {
        font-size: .78rem;
        font-weight: 700;
        color: #8a6a10;
    }
    .fee-live-preview-text { font-weight: 800; color: var(--fc-ink); }
    .contract-fee-off-hint {
        display: flex;
        align-items: flex-start;
        gap: .35rem;
        color: #a1a5b7;
        font-size: .9rem;
        font-weight: 600;
    }
    .fee-tiers-rows .fee-tier-row {
        display: grid;
        grid-template-columns: 1fr 1fr 1fr auto;
        gap: .5rem;
        margin-bottom: .5rem;
        align-items: center;
    }
    .contract-fee-percentage-input {
        font-size: 1.1rem;
        font-weight: 700;
    }
    .fcf-optional summary {
        cursor: pointer;
        font-weight: 700;
        color: var(--fc-muted);
        list-style: none;
    }
    .fcf-optional summary::-webkit-details-marker { display: none; }
    @media (max-width: 767.98px) {
        .fee-tiers-rows .fee-tier-row { grid-template-columns: 1fr 1fr; }
        .franchise-contract-form .fcf-section::before { display: none; }
    }
</style>
