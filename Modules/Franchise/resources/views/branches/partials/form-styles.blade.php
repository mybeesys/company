<style>
    .franchise-branch-form {
        --fb-brand: var(--bs-primary, #e9b71f);
        --fb-brand-ink: var(--bs-primary-inverse, #1e2129);
        --fb-brand-soft: var(--bs-primary-light, #fdf6e3);
        --fb-line: #ece7d8;
        --fb-ink: #1e2129;
        --fb-muted: #7e8299;
        --fb-soft: #fbf8ef;
        --fb-surface: #ffffff;
    }
    .franchise-branch-form .fbf-hero {
        border: 1px solid var(--fb-line);
        border-radius: 1.25rem;
        padding: 1.5rem 1.7rem;
        background:
            radial-gradient(920px 240px at 100% -28%, color-mix(in srgb, var(--fb-brand) 22%, transparent), transparent 58%),
            linear-gradient(155deg, #fff 0%, var(--fb-soft) 100%);
        margin-bottom: 1.5rem;
        box-shadow: 0 12px 28px rgba(30, 33, 41, 0.045);
        animation: fbf-rise .45s ease both;
    }
    .franchise-branch-form .fbf-layout {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(260px, 330px);
        gap: 1.35rem;
        align-items: start;
    }
    .franchise-branch-form .fbf-section {
        border: 1px solid var(--fb-line);
        border-radius: 1.15rem;
        background: var(--fb-surface);
        padding: 1.4rem 1.55rem;
        margin-bottom: 1.15rem;
        box-shadow: 0 8px 22px rgba(30, 33, 41, 0.035);
        position: relative;
        animation: fbf-rise .5s ease both;
    }
    .franchise-branch-form .fbf-section:nth-child(2) { animation-delay: .04s; }
    .franchise-branch-form .fbf-section:nth-child(3) { animation-delay: .08s; }
    .franchise-branch-form .fbf-section:nth-child(4) { animation-delay: .12s; }
    .franchise-branch-form .fbf-section::before {
        content: "";
        position: absolute;
        inset-inline-start: 0;
        top: 1rem;
        bottom: 1rem;
        width: 4px;
        border-radius: 999px;
        background: var(--fb-brand);
    }
    .franchise-branch-form .fbf-section-head {
        display: flex;
        align-items: flex-start;
        gap: .85rem;
        margin-bottom: 1.15rem;
    }
    .franchise-branch-form .fbf-section-icon {
        width: 2.55rem;
        height: 2.55rem;
        border-radius: .85rem;
        display: grid;
        place-items: center;
        background: var(--fb-brand-soft);
        color: var(--fb-brand-ink);
        flex-shrink: 0;
    }
    .franchise-branch-form .fbf-section-title {
        font-size: 1.06rem;
        font-weight: 800;
        color: var(--fb-ink);
        margin: 0 0 .2rem;
    }
    .franchise-branch-form .fbf-section-hint {
        color: var(--fb-muted);
        font-size: .88rem;
        margin: 0;
        line-height: 1.45;
    }
    .franchise-branch-form .form-control-solid,
    .franchise-branch-form .form-select-solid {
        border: 1px solid #e8e2d2;
        background: #fffef9;
        transition: border-color .18s ease, box-shadow .18s ease;
    }
    .franchise-branch-form .form-control-solid:focus,
    .franchise-branch-form .form-select-solid:focus {
        border-color: color-mix(in srgb, var(--fb-brand) 55%, #e8e2d2);
        box-shadow: 0 0 0 .2rem color-mix(in srgb, var(--fb-brand) 18%, transparent);
    }
    .franchise-branch-form .fbf-quota {
        border: 1px dashed color-mix(in srgb, var(--fb-brand) 40%, #e4decb);
        border-radius: 1rem;
        background: var(--fb-brand-soft);
        padding: 1rem 1.1rem;
        margin-top: 1rem;
    }
    .franchise-branch-form .fbf-quota-top {
        display: flex;
        justify-content: space-between;
        gap: .75rem;
        flex-wrap: wrap;
        margin-bottom: .65rem;
    }
    .franchise-branch-form .fbf-quota-label {
        font-weight: 800;
        color: var(--fb-ink);
        font-size: .92rem;
    }
    .franchise-branch-form .fbf-quota-count {
        font-weight: 700;
        color: #8a6a10;
        font-size: .86rem;
    }
    .franchise-branch-form .fbf-quota-bar {
        height: .55rem;
        border-radius: 999px;
        background: #efe8d4;
        overflow: hidden;
    }
    .franchise-branch-form .fbf-quota-fill {
        height: 100%;
        width: 0%;
        border-radius: 999px;
        background: linear-gradient(90deg, var(--fb-brand), #f0cb4a);
        transition: width .35s ease;
    }
    .franchise-branch-form .fbf-quota-fill.is-full {
        background: linear-gradient(90deg, #f1416c, #f5678a);
    }
    .franchise-branch-form .fbf-quota-hint {
        margin-top: .55rem;
        color: var(--fb-muted);
        font-size: .8rem;
        font-weight: 600;
    }
    .franchise-branch-form .fbf-status-toggle {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        border: 1px solid var(--fb-line);
        border-radius: 1rem;
        padding: 1rem 1.15rem;
        background: linear-gradient(165deg, #fff 0%, var(--fb-soft) 160%);
    }
    .franchise-branch-form .fbf-preview {
        position: sticky;
        top: 1rem;
        border: 1px solid var(--fb-line);
        border-radius: 1.25rem;
        background:
            radial-gradient(420px 180px at 0% 0%, color-mix(in srgb, var(--fb-brand) 18%, transparent), transparent 60%),
            linear-gradient(180deg, #fff 0%, var(--fb-soft) 140%);
        padding: 1.35rem 1.4rem;
        box-shadow: 0 14px 32px rgba(30, 33, 41, 0.05);
        animation: fbf-rise .55s ease .1s both;
    }
    .franchise-branch-form .fbf-preview-label {
        color: var(--fb-muted);
        font-size: .78rem;
        font-weight: 700;
        letter-spacing: .02em;
        text-transform: uppercase;
        margin-bottom: 1rem;
    }
    .franchise-branch-form .fbf-preview-mark {
        width: 4.5rem;
        height: 4.5rem;
        border-radius: 1.15rem;
        display: grid;
        place-items: center;
        font-size: 1.35rem;
        font-weight: 800;
        color: var(--fb-brand-ink);
        background: var(--fb-brand-soft);
        border: 3px solid color-mix(in srgb, var(--fb-brand) 35%, transparent);
        box-shadow: 0 8px 18px color-mix(in srgb, var(--fb-brand) 22%, transparent);
        margin-bottom: 1rem;
        position: relative;
        overflow: hidden;
        transition: transform .25s ease;
    }
    .franchise-branch-form .fbf-preview-mark::after {
        content: "";
        position: absolute;
        inset-inline-end: 0;
        bottom: 0;
        width: 1.1rem;
        height: 1.1rem;
        border-radius: .35rem 0 0 0;
        background: var(--preview-theme, var(--fb-brand));
    }
    .franchise-branch-form .fbf-preview-mark.is-pulse { transform: scale(1.05); }
    .franchise-branch-form .fbf-preview-name {
        font-size: 1.2rem;
        font-weight: 800;
        color: var(--fb-ink);
        line-height: 1.3;
        word-break: break-word;
        margin-bottom: .25rem;
        min-height: 1.55rem;
    }
    .franchise-branch-form .fbf-preview-sub {
        color: var(--fb-muted);
        font-weight: 600;
        font-size: .9rem;
        margin-bottom: 1rem;
        min-height: 1.25rem;
    }
    .franchise-branch-form .fbf-preview-chips {
        display: flex;
        flex-wrap: wrap;
        gap: .45rem;
        margin-bottom: 1.1rem;
    }
    .franchise-branch-form .fbf-chip {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        border-radius: .7rem;
        padding: .4rem .7rem;
        font-size: .78rem;
        font-weight: 700;
        background: #fff;
        border: 1px solid var(--fb-line);
        color: var(--fb-ink);
        max-width: 100%;
        word-break: break-word;
    }
    .franchise-branch-form .fbf-chip.muted { color: #a1a5b7; background: #f8f8fb; }
    .franchise-branch-form .fbf-preview-meta {
        display: flex;
        flex-direction: column;
        gap: .65rem;
    }
    .franchise-branch-form .fbf-preview-meta .row-item {
        display: flex;
        gap: .65rem;
        align-items: flex-start;
        font-size: .86rem;
    }
    .franchise-branch-form .fbf-preview-meta .k {
        min-width: 4.75rem;
        color: var(--fb-muted);
        font-weight: 600;
    }
    .franchise-branch-form .fbf-preview-meta .v {
        color: var(--fb-ink);
        font-weight: 700;
        word-break: break-word;
    }
    .franchise-branch-form .fbf-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .75rem;
        justify-content: flex-end;
        padding: .35rem 0 2rem;
        animation: fbf-rise .5s ease .16s both;
    }
    @keyframes fbf-rise {
        from { opacity: 0; transform: translateY(8px); }
        to { opacity: 1; transform: translateY(0); }
    }
    @media (max-width: 991.98px) {
        .franchise-branch-form .fbf-layout { grid-template-columns: 1fr; }
        .franchise-branch-form .fbf-preview { position: static; }
    }
    @media (max-width: 767.98px) {
        .franchise-branch-form .fbf-hero { padding: 1.2rem; }
        .franchise-branch-form .fbf-section { padding: 1.15rem 1.2rem; }
        .franchise-branch-form .fbf-section::before { display: none; }
    }
</style>
