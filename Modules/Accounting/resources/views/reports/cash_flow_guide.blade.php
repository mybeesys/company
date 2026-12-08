@extends('layouts.app')
@section('title', __('accounting::lang.cf_guide_title'))

@section('css')
<style>
    .cf-guide-page {
        --cfg-ink: #1e293b;
        --cfg-muted: #64748b;
        --cfg-line: #e8eef5;
        --cfg-soft: #f8fafc;
        --cfg-primary: var(--bs-primary, #e9b71f);
        --cfg-primary-rgb: var(--bs-primary-rgb, 233, 183, 31);
        --cfg-primary-ink: var(--bs-primary-inverse, #1e2129);
        --cfg-primary-soft: var(--bs-primary-light, #fdf6e3);
        --cfg-primary-active: var(--bs-primary-active, #d1a41b);
    }
    .cf-guide-page .cfg-toolbar {
        display: flex; flex-wrap: wrap; gap: .6rem 1rem; align-items: center;
        justify-content: space-between; margin-bottom: 1rem;
    }
    .cf-guide-page .cfg-title { margin: 0; font-size: 1.2rem; font-weight: 700; color: var(--cfg-ink); letter-spacing: -.01em; }
    .cf-guide-page .cfg-sub { margin: .15rem 0 0; color: var(--cfg-muted); font-size: .8rem; max-width: 46rem; }
    .cf-guide-page .cfg-brief {
        border: 1px dashed rgba(var(--cfg-primary-rgb), .35);
        background: var(--cfg-primary-soft);
        border-radius: 10px;
        padding: .7rem 1rem; margin-bottom: 1rem; font-size: .82rem; color: #334155;
    }
    .cf-guide-page .cfg-brief strong { color: var(--cfg-ink); }
    .cf-guide-page .cfg-status {
        border-radius: 10px; padding: .65rem 1rem; margin-bottom: 1rem;
        display: flex; flex-wrap: wrap; gap: .5rem 1.25rem; align-items: center; justify-content: space-between;
        font-size: .82rem;
    }
    .cf-guide-page .cfg-status.is-ok { background: #eafff3; border: 1px solid #b7f0d0; color: #0f7b46; }
    .cf-guide-page .cfg-status.is-warn {
        background: var(--cfg-primary-soft);
        border: 1px solid rgba(var(--cfg-primary-rgb), .35);
        color: var(--cfg-primary-active);
    }
    .cf-guide-page .cfg-shell { display: flex; flex-direction: row; gap: 1.1rem; align-items: stretch; }
    @media (max-width: 991.98px) {
        .cf-guide-page .cfg-shell { flex-direction: column; }
    }
    .cf-guide-page .cfg-nav {
        flex: 0 0 200px; min-width: 180px;
        border-radius: 12px; background: #fff; box-shadow: 0 1px 2px rgba(15,23,42,.04);
        border: 1px solid var(--cfg-line); padding: .75rem; align-self: flex-start;
        position: sticky; top: 1rem;
    }
    .cf-guide-page .cfg-nav .nav-link {
        border-radius: 8px; color: #334155; font-size: .86rem; font-weight: 600;
        padding: .7rem .85rem; margin-bottom: .25rem;
    }
    .cf-guide-page .cfg-nav .nav-link.active {
        background: var(--cfg-primary);
        color: var(--cfg-primary-ink);
        box-shadow: 0 6px 16px rgba(var(--cfg-primary-rgb), .28);
    }
    .cf-guide-page .cfg-nav .nav-link .cfg-nav-count {
        float: inline-end; font-size: .72rem; opacity: .85; font-weight: 700;
    }
    .cf-guide-page .cfg-panel { flex: 1 1 auto; min-width: 0; }
    .cf-guide-page .cfg-actions {
        display: flex; flex-wrap: wrap; gap: .45rem; margin-bottom: .85rem;
    }
    .cf-guide-page .cfg-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
    @media (max-width: 767.98px) {
        .cf-guide-page .cfg-grid { grid-template-columns: 1fr; }
    }
    .cf-guide-page .cfg-card {
        border: 1px solid var(--cfg-line); border-radius: 10px; background: #fff;
        overflow: hidden; height: 100%; display: flex; flex-direction: column;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .cf-guide-page .cfg-card:hover {
        border-color: rgba(var(--cfg-primary-rgb), .45);
        box-shadow: 0 4px 14px rgba(15,23,42,.04);
    }
    .cf-guide-page .cfg-card.is-missing { border-color: #f3c6d0; }
    .cf-guide-page .cfg-card.is-locked { background: var(--cfg-soft); }
    .cf-guide-page .cfg-card-head {
        display: flex; align-items: flex-start; justify-content: space-between; gap: .5rem;
        min-height: 46px; padding: .55rem .8rem; background: #f9f9f9; border-bottom: 1px solid var(--cfg-line);
    }
    .cf-guide-page .cfg-card-title { margin: 0; font-size: .86rem; font-weight: 700; color: var(--cfg-ink); line-height: 1.35; }
    .cf-guide-page .cfg-card-body { padding: .7rem .8rem .8rem; flex: 1 1 auto; }
    .cf-guide-page .cfg-meta {
        display: flex; flex-wrap: wrap; gap: .35rem .55rem; align-items: center;
        margin: 0 0 .55rem; font-size: .72rem; color: var(--cfg-muted);
    }
    .cf-guide-page .cfg-chip {
        display: inline-flex; align-items: center; gap: .25rem;
        border-radius: 999px; padding: .12rem .45rem;
        background: var(--cfg-primary-soft);
        color: var(--cfg-primary-active);
        font-weight: 600; letter-spacing: .01em;
    }
    .cf-guide-page .cfg-note { margin: 0 0 .55rem; font-size: .75rem; color: #526277; line-height: 1.45; }
    .cf-guide-page .cfg-label { font-size: .75rem; font-weight: 600; color: #475569; margin-bottom: .25rem; }
    .cf-guide-page .cfg-badge {
        flex-shrink: 0; border-radius: 999px; padding: .18rem .5rem; font-size: .68rem; font-weight: 700;
        white-space: nowrap;
    }
    .cf-guide-page .cfg-badge.mapped { background: #e8fff3; color: #0f7b46; }
    .cf-guide-page .cfg-badge.suggested {
        background: var(--cfg-primary-soft);
        color: var(--cfg-primary-active);
    }
    .cf-guide-page .cfg-badge.missing { background: #fff5f8; color: #b42318; }
    .cf-guide-page .cfg-badge.locked { background: #eef2f6; color: #475569; }
    .cf-guide-page .select2-container .select2-selection--single { min-height: 38px; border-radius: 8px; }
    .cf-guide-page .select2-container .select2-selection--multiple { min-height: 38px; border-radius: 8px; }
    .cf-guide-page .cfg-foot-actions {
        display: flex; flex-wrap: wrap; gap: .5rem; margin-top: 1.1rem; padding-top: .85rem;
        border-top: 1px solid var(--cfg-line);
    }
</style>
@stop

@section('content')
@php
    $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';
    $fp = $fingerprint ?? ($guide['fingerprint'] ?? []);
    $isDefaultLike = !empty($fp['is_default_like']);
    $matchPct = round(((float) ($fp['match_ratio'] ?? 0)) * 100);
    $sections = $guide['sections'] ?? [];
@endphp

<div class="container-fluid cf-guide-page">
    <div class="cfg-toolbar">
        <div class="min-w-0">
            <div class="text-muted small">@lang('accounting::lang.cash_flow_statement')</div>
            <h1 class="cfg-title">@lang('accounting::lang.cf_guide_title')</h1>
            <p class="cfg-sub">@lang('accounting::lang.cf_guide_intro')</p>
        </div>
        <a href="{{ route('cash-flow') }}" class="btn btn-sm btn-light">@lang('accounting::lang.cf_guide_back_report')</a>
    </div>

    @if(session('status'))
        <div class="alert alert-success py-2 mb-3">{{ session('status') }}</div>
    @endif

    @if(empty($guide['table_ready']))
        <div class="alert alert-warning py-2 mb-3">@lang('accounting::lang.cf_guide_migration_needed')</div>
    @endif

    <div class="cfg-brief">
        <strong>@lang('accounting::lang.cf_guide_what_title')</strong>
        — @lang('accounting::lang.cf_guide_what_body')
        <span class="text-muted">
            @lang('accounting::lang.cf_guide_what_op')
            · @lang('accounting::lang.cf_guide_what_inv')
            · @lang('accounting::lang.cf_guide_what_fin')
            · @lang('accounting::lang.cf_guide_what_cash')
        </span>
    </div>

    <div class="cfg-status {{ $isDefaultLike ? 'is-ok' : 'is-warn' }}">
        <div class="min-w-0">
            <strong>
                @if($isDefaultLike)
                    @lang('accounting::lang.cf_guide_coa_default_like')
                @else
                    @lang('accounting::lang.cf_guide_coa_custom')
                @endif
            </strong>
            <span class="mx-1">·</span>
            @lang('accounting::lang.cf_guide_coa_match', ['pct' => $matchPct])
            @if(!$isDefaultLike)
                <div class="mt-1">@lang('accounting::lang.cf_guide_coa_custom_note')</div>
            @endif
            @if(!empty($fp['missing']))
                <div class="mt-1 opacity-75">
                    @lang('accounting::lang.cf_guide_coa_missing_sigs'): {{ implode(', ', $fp['missing']) }}
                </div>
            @endif
        </div>
        <div class="text-nowrap fw-semibold">
            @lang('accounting::lang.cf_guide_mapped_count', ['count' => $guide['mapped_count'] ?? 0])
            <span class="mx-1">·</span>
            @lang('accounting::lang.cf_guide_missing_count', ['count' => $guide['missing_count'] ?? 0])
        </div>
    </div>

    <form method="POST" action="{{ route('cash-flow.guide.store') }}" id="cfGuideForm">
        @csrf

        <div class="cfg-shell">
            <ul class="nav nav-pills flex-md-column cfg-nav" role="tablist">
                @foreach($sections as $i => $section)
                    @php
                        $secLabel = $locale === 'ar' ? ($section['label_ar'] ?? '') : ($section['label_en'] ?? '');
                        $paneId = 'cfg-sec-'.$section['key'];
                    @endphp
                    <li class="nav-item w-100" role="presentation">
                        <a class="nav-link {{ $i === 0 ? 'active' : '' }}"
                           data-bs-toggle="tab"
                           href="#{{ $paneId }}"
                           role="tab"
                           aria-selected="{{ $i === 0 ? 'true' : 'false' }}">
                            {{ $secLabel }}
                            @if(($section['missing_count'] ?? 0) > 0)
                                <span class="cfg-nav-count">{{ $section['missing_count'] }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="cfg-panel tab-content">
                <div class="cfg-actions">
                    <button type="submit" name="guide_action" value="save" class="btn btn-primary btn-sm" @disabled(empty($guide['table_ready']))>
                        @lang('accounting::lang.cf_guide_save')
                    </button>
                    <button type="submit" name="guide_action" value="seed_empty" class="btn btn-light-primary btn-sm" @disabled(empty($guide['table_ready']))>
                        @lang('accounting::lang.cf_guide_seed_empty')
                    </button>
                    <button type="submit" name="guide_action" value="seed_overwrite" class="btn btn-light btn-sm" @disabled(empty($guide['table_ready']))>
                        @lang('accounting::lang.cf_guide_seed_overwrite')
                    </button>
                </div>

                @foreach($sections as $i => $section)
                    @php $paneId = 'cfg-sec-'.$section['key']; @endphp
                    <div class="tab-pane fade {{ $i === 0 ? 'show active' : '' }}" id="{{ $paneId }}" role="tabpanel">
                        <div class="cfg-grid">
                            @foreach(($section['lines'] ?? []) as $line)
                                @php
                                    $label = $locale === 'ar' ? $line['label_ar'] : $line['label_en'];
                                    $hint = $locale === 'ar' ? $line['hint_ar'] : $line['hint_en'];
                                    $selected = $line['saved_account_ids'] !== []
                                        ? $line['saved_account_ids']
                                        : ($line['suggested_account_ids'] ?? []);
                                    $multiple = !empty($line['allow_multiple']);
                                    $mappable = !empty($line['mappable']);
                                    $status = $mappable ? ($line['status'] ?? 'missing') : 'locked';
                                    $badgeClass = match ($status) {
                                        'mapped' => 'mapped',
                                        'suggested' => 'suggested',
                                        'missing' => 'missing',
                                        default => 'locked',
                                    };
                                    $badgeLabel = match ($status) {
                                        'mapped' => __('accounting::lang.cf_guide_status_mapped'),
                                        'suggested' => __('accounting::lang.cf_guide_status_suggested'),
                                        'missing' => __('accounting::lang.cf_guide_status_missing'),
                                        default => __('accounting::lang.cf_guide_status_locked'),
                                    };
                                    $cardState = ! $mappable ? 'is-locked' : ($status === 'missing' ? 'is-missing' : '');
                                @endphp
                                <div class="cfg-card {{ $cardState }}">
                                    <div class="cfg-card-head">
                                        <h6 class="cfg-card-title">{{ $label }}</h6>
                                        <span class="cfg-badge {{ $badgeClass }}">{{ $badgeLabel }}</span>
                                    </div>
                                    <div class="cfg-card-body">
                                        <div class="cfg-meta">
                                            @if(!empty($line['formula_label']))
                                                <span title="@lang('accounting::lang.cf_guide_formula_label')">{{ $line['formula_label'] }}</span>
                                            @endif
                                            @if(!empty($line['gl_prefixes']))
                                                <span class="cfg-chip">{{ implode(' · ', $line['gl_prefixes']) }}</span>
                                            @endif
                                        </div>
                                        <p class="cfg-note">{{ $hint }}</p>

                                        @if($mappable)
                                            <div class="cfg-label">@lang('accounting::lang.account')</div>
                                            <select
                                                class="form-select form-select-solid form-select-sm cf-guide-account-select"
                                                name="maps[{{ $line['key'] }}]{{ $multiple ? '[]' : '' }}"
                                                @if($multiple) multiple @endif
                                                data-placeholder="@lang('messages.select')"
                                            >
                                                @unless($multiple)
                                                    <option value="">@lang('messages.select')</option>
                                                @endunless
                                                @foreach($accounts as $account)
                                                    @php
                                                        $optLabel = $locale === 'ar'
                                                            ? trim(($account->gl_code ?? '').' - '.($account->name_ar ?: $account->name_en))
                                                            : trim(($account->gl_code ?? '').' - '.($account->name_en ?: $account->name_ar));
                                                        $isSelected = in_array((int) $account->id, array_map('intval', $selected), true);
                                                    @endphp
                                                    <option value="{{ $account->id }}" @selected($isSelected)>{{ $optLabel }}</option>
                                                @endforeach
                                            </select>
                                        @else
                                            <div class="small text-muted mb-0">
                                                @if(($line['locked_reason'] ?? '') === 'pl_net_auto')
                                                    @lang('accounting::lang.cf_guide_locked_pl_net')
                                                @else
                                                    @lang('accounting::lang.cf_guide_locked_derived')
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <div class="cfg-foot-actions">
                    <button type="submit" name="guide_action" value="save" class="btn btn-primary" style="border-radius: 6px; min-width: 160px;" @disabled(empty($guide['table_ready']))>
                        @lang('accounting::lang.cf_guide_save')
                    </button>
                    <a href="{{ route('cash-flow') }}" class="btn btn-light" style="border-radius: 6px;">@lang('accounting::lang.cf_guide_back_report')</a>
                </div>
            </div>
        </div>
    </form>
</div>
@stop

@section('script')
<script>
    $(function () {
        if (!window.jQuery || !$.fn.select2) {
            return;
        }

        const placeholder = @json(__('messages.select'));
        const dir = @json(app()->getLocale() === 'ar' ? 'rtl' : 'ltr');
        const $dropdownParent = $('.cf-guide-page').first().length
            ? $('.cf-guide-page').first()
            : $(document.body);

        function initGuideSelect2InPane(pane) {
            const $pane = $(pane);
            if (!$pane.length) {
                return;
            }

            $pane.find('.cf-guide-account-select').each(function () {
                const $el = $(this);
                const currentVal = $el.val();

                if ($el.hasClass('select2-hidden-accessible')) {
                    $el.select2('destroy');
                }

                $el.select2({
                    width: '100%',
                    allowClear: !$el.prop('multiple'),
                    placeholder: placeholder,
                    dir: dir,
                    dropdownParent: $dropdownParent
                });

                if (currentVal !== null && currentVal !== undefined && currentVal !== '') {
                    $el.val(currentVal).trigger('change.select2');
                }
            });
        }

        function initActiveGuidePane() {
            const active = document.querySelector('.cf-guide-page .tab-pane.active.show')
                || document.querySelector('.cf-guide-page .tab-pane.active')
                || document.querySelector('.cf-guide-page .tab-pane');
            if (active) {
                initGuideSelect2InPane(active);
            }
        }

        initActiveGuidePane();

        $(document).on('shown.bs.tab', 'a[data-bs-toggle="tab"][href^="#cfg-sec-"]', function (e) {
            const href = $(e.target).attr('href');
            if (href) {
                initGuideSelect2InPane(href);
            }
        });
    });
</script>
@stop
