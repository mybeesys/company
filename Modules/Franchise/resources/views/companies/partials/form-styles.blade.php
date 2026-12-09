<style>
    .franchise-company-form {
        --fc-brand: var(--bs-primary, #e9b71f);
        --fc-brand-ink: var(--bs-primary-inverse, #1e2129);
        --fc-brand-soft: var(--bs-primary-light, #fdf6e3);
        --fc-brand-active: var(--bs-primary-active, #d1a41b);
        --fc-line: #ece7d8;
        --fc-ink: #1e2129;
        --fc-muted: #7e8299;
        --fc-soft: #fbf8ef;
        --fc-surface: #ffffff;
    }
    .franchise-company-form .fcf-hero {
        border: 1px solid var(--fc-line);
        border-radius: 1.25rem;
        padding: 1.5rem 1.7rem;
        background:
            radial-gradient(920px 240px at 100% -28%, color-mix(in srgb, var(--fc-brand) 22%, transparent), transparent 58%),
            linear-gradient(155deg, #fff 0%, var(--fc-soft) 100%);
        margin-bottom: 1.5rem;
        box-shadow: 0 12px 28px rgba(30, 33, 41, 0.045);
        animation: fcf-rise .45s ease both;
    }
    .franchise-company-form .fcf-layout {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(260px, 320px);
        gap: 1.35rem;
        align-items: start;
    }
    .franchise-company-form .fcf-section {
        border: 1px solid var(--fc-line);
        border-radius: 1.15rem;
        background: var(--fc-surface);
        padding: 1.4rem 1.55rem;
        margin-bottom: 1.15rem;
        box-shadow: 0 8px 22px rgba(30, 33, 41, 0.035);
        position: relative;
        animation: fcf-rise .5s ease both;
    }
    .franchise-company-form .fcf-section:nth-child(2) { animation-delay: .04s; }
    .franchise-company-form .fcf-section:nth-child(3) { animation-delay: .08s; }
    .franchise-company-form .fcf-section:nth-child(4) { animation-delay: .12s; }
    .franchise-company-form .fcf-section::before {
        content: "";
        position: absolute;
        inset-inline-start: 0;
        top: 1rem;
        bottom: 1rem;
        width: 4px;
        border-radius: 999px;
        background: var(--fc-brand);
    }
    .franchise-company-form .fcf-section-head {
        display: flex;
        align-items: flex-start;
        gap: .85rem;
        margin-bottom: 1.15rem;
    }
    .franchise-company-form .fcf-section-icon {
        width: 2.55rem;
        height: 2.55rem;
        border-radius: .85rem;
        display: grid;
        place-items: center;
        background: var(--fc-brand-soft);
        color: var(--fc-brand-ink);
        flex-shrink: 0;
    }
    .franchise-company-form .fcf-section-title {
        font-size: 1.06rem;
        font-weight: 800;
        color: var(--fc-ink);
        margin: 0 0 .2rem;
        line-height: 1.3;
    }
    .franchise-company-form .fcf-section-hint {
        color: var(--fc-muted);
        font-size: .88rem;
        margin: 0;
        line-height: 1.45;
    }
    .franchise-company-form .fcf-field label {
        color: var(--fc-ink);
    }
    .franchise-company-form .form-control-solid,
    .franchise-company-form .form-select-solid {
        border: 1px solid #e8e2d2;
        background: #fffef9;
        transition: border-color .18s ease, box-shadow .18s ease;
    }
    .franchise-company-form .form-control-solid:focus,
    .franchise-company-form .form-select-solid:focus {
        border-color: color-mix(in srgb, var(--fc-brand) 55%, #e8e2d2);
        box-shadow: 0 0 0 .2rem color-mix(in srgb, var(--fc-brand) 18%, transparent);
    }
    .franchise-company-form .fcf-perm-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: .75rem;
    }
    .franchise-company-form .fcf-perm-card {
        position: relative;
        border: 1px solid var(--fc-line);
        border-radius: 1rem;
        background: linear-gradient(165deg, #fff 0%, var(--fc-soft) 160%);
        padding: 1rem .95rem;
        cursor: pointer;
        transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
        min-height: 100%;
        user-select: none;
    }
    .franchise-company-form .fcf-perm-card:hover {
        border-color: color-mix(in srgb, var(--fc-brand) 40%, var(--fc-line));
        transform: translateY(-1px);
    }
    .franchise-company-form .fcf-perm-card.is-active {
        border-color: color-mix(in srgb, var(--fc-brand) 55%, transparent);
        box-shadow: 0 10px 22px color-mix(in srgb, var(--fc-brand) 22%, transparent);
        background: linear-gradient(165deg, #fff 0%, var(--fc-brand-soft) 130%);
    }
    .franchise-company-form .fcf-perm-card input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }
    .franchise-company-form .fcf-perm-card .perm-title {
        font-weight: 800;
        font-size: .92rem;
        color: var(--fc-ink);
        margin-bottom: .35rem;
        display: flex;
        align-items: center;
        gap: .4rem;
    }
    .franchise-company-form .fcf-perm-card .perm-desc {
        color: var(--fc-muted);
        font-size: .8rem;
        line-height: 1.4;
        font-weight: 600;
    }
    .franchise-company-form .fcf-perm-card .perm-dot {
        width: .55rem;
        height: .55rem;
        border-radius: 999px;
        background: #c4c7d4;
        flex-shrink: 0;
    }
    .franchise-company-form .fcf-perm-card.is-active .perm-dot {
        background: var(--fc-brand);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--fc-brand) 25%, transparent);
    }
    .franchise-company-form .fcf-preview {
        position: sticky;
        top: 1rem;
        border: 1px solid var(--fc-line);
        border-radius: 1.25rem;
        background:
            radial-gradient(420px 180px at 0% 0%, color-mix(in srgb, var(--fc-brand) 18%, transparent), transparent 60%),
            linear-gradient(180deg, #fff 0%, var(--fc-soft) 140%);
        padding: 1.35rem 1.4rem;
        box-shadow: 0 14px 32px rgba(30, 33, 41, 0.05);
        animation: fcf-rise .55s ease .1s both;
    }
    .franchise-company-form .fcf-preview-label {
        color: var(--fc-muted);
        font-size: .78rem;
        font-weight: 700;
        letter-spacing: .02em;
        text-transform: uppercase;
        margin-bottom: 1rem;
    }
    .franchise-company-form .fcf-preview-avatar {
        width: 4.5rem;
        height: 4.5rem;
        border-radius: 999px;
        display: grid;
        place-items: center;
        font-size: 1.55rem;
        font-weight: 800;
        color: var(--fc-brand-ink);
        background: var(--fc-brand-soft);
        border: 3px solid color-mix(in srgb, var(--fc-brand) 35%, transparent);
        box-shadow: 0 8px 18px color-mix(in srgb, var(--fc-brand) 22%, transparent);
        margin-bottom: 1rem;
        transition: transform .25s ease;
    }
    .franchise-company-form .fcf-preview-avatar.is-pulse {
        transform: scale(1.05);
    }
    .franchise-company-form .fcf-preview-name {
        font-size: 1.25rem;
        font-weight: 800;
        color: var(--fc-ink);
        line-height: 1.3;
        word-break: break-word;
        margin-bottom: .25rem;
        min-height: 1.6rem;
    }
    .franchise-company-form .fcf-preview-sub {
        color: var(--fc-muted);
        font-weight: 600;
        font-size: .9rem;
        margin-bottom: 1.1rem;
        min-height: 1.25rem;
    }
    .franchise-company-form .fcf-preview-chips {
        display: flex;
        flex-wrap: wrap;
        gap: .45rem;
        margin-bottom: 1.15rem;
    }
    .franchise-company-form .fcf-chip {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        border-radius: .7rem;
        padding: .4rem .7rem;
        font-size: .78rem;
        font-weight: 700;
        background: #fff;
        border: 1px solid var(--fc-line);
        color: var(--fc-ink);
        max-width: 100%;
        word-break: break-word;
    }
    .franchise-company-form .fcf-chip.muted {
        color: #a1a5b7;
        background: #f8f8fb;
    }
    .franchise-company-form .fcf-preview-meta {
        display: flex;
        flex-direction: column;
        gap: .65rem;
    }
    .franchise-company-form .fcf-preview-meta .row-item {
        display: flex;
        gap: .65rem;
        align-items: flex-start;
        font-size: .86rem;
    }
    .franchise-company-form .fcf-preview-meta .k {
        min-width: 4.5rem;
        color: var(--fc-muted);
        font-weight: 600;
    }
    .franchise-company-form .fcf-preview-meta .v {
        color: var(--fc-ink);
        font-weight: 700;
        word-break: break-word;
    }
    .franchise-company-form .fcf-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .75rem;
        justify-content: flex-end;
        padding: .35rem 0 2rem;
        animation: fcf-rise .5s ease .16s both;
    }
    @keyframes fcf-rise {
        from { opacity: 0; transform: translateY(8px); }
        to { opacity: 1; transform: translateY(0); }
    }
    @media (max-width: 991.98px) {
        .franchise-company-form .fcf-layout { grid-template-columns: 1fr; }
        .franchise-company-form .fcf-preview { position: static; }
        .franchise-company-form .fcf-perm-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 767.98px) {
        .franchise-company-form .fcf-hero { padding: 1.2rem; }
        .franchise-company-form .fcf-section { padding: 1.15rem 1.2rem; }
        .franchise-company-form .fcf-section::before { display: none; }
    }
</style>
