@extends('layouts.app')
@section('title', __('accounting::lang.cf_guide_title'))

@section('css')
<style>
    .cf-guide-wrap { max-width: 1100px; }
    .cf-guide-hero {
        border-radius: 14px;
        padding: 1.25rem 1.5rem;
        background: linear-gradient(135deg, #f4f8fb 0%, #eef5f1 55%, #f7f3ea 100%);
        border: 1px solid rgba(27, 132, 255, 0.08);
        margin-bottom: 1.25rem;
    }
    .cf-guide-hero h1 { font-size: 1.45rem; font-weight: 700; margin: 0 0 .35rem; color: #1e293b; }
    .cf-guide-section-card { border: 1px solid #e8eef5; border-radius: 12px; margin-bottom: 1rem; overflow: hidden; }
    .cf-guide-section-card .card-header {
        background: #f8fafc;
        border-bottom: 1px solid #e8eef5;
        padding: .85rem 1.1rem;
    }
    .cf-guide-line {
        border-bottom: 1px solid #f1f5f9;
        padding: 1rem 1.1rem;
    }
    .cf-guide-line:last-child { border-bottom: 0; }
    .cf-guide-line.locked { background: #fcfcfd; opacity: .92; }
    .cf-guide-formula { font-size: .78rem; color: #64748b; }
    .cf-guide-hint { font-size: .8rem; color: #64748b; margin-top: .35rem; }
    .cf-guide-badge-mapped { background: #e8fff3; color: #0f7b46; }
    .cf-guide-badge-suggested { background: #fff8dd; color: #9a6b00; }
    .cf-guide-badge-missing { background: #fff5f8; color: #b42318; }
    .cf-guide-badge-locked { background: #f1f5f9; color: #475569; }
</style>
@stop

@section('content')
@php
    $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';
    $fp = $fingerprint ?? ($guide['fingerprint'] ?? []);
    $isDefaultLike = !empty($fp['is_default_like']);
    $matchPct = round(((float) ($fp['match_ratio'] ?? 0)) * 100);
@endphp

<div class="container-fluid cf-guide-wrap">
    <div class="cf-guide-hero">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div class="flex-grow-1 min-w-0">
                <div class="text-muted small mb-1">@lang('accounting::lang.cash_flow_statement')</div>
                <h1>@lang('accounting::lang.cf_guide_title')</h1>
                <p class="text-muted small mb-0">@lang('accounting::lang.cf_guide_intro')</p>
            </div>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <a href="{{ route('cash-flow') }}" class="btn btn-sm btn-light">@lang('accounting::lang.cf_guide_back_report')</a>
            </div>
        </div>
    </div>

    @if(session('status'))
        <div class="alert alert-success py-2">{{ session('status') }}</div>
    @endif

    @if(empty($guide['table_ready']))
        <div class="alert alert-warning">
            @lang('accounting::lang.cf_guide_migration_needed')
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h5 class="fw-bold mb-2">@lang('accounting::lang.cf_guide_what_title')</h5>
            <p class="text-muted mb-2">@lang('accounting::lang.cf_guide_what_body')</p>
            <ul class="text-muted small mb-0">
                <li>@lang('accounting::lang.cf_guide_what_op')</li>
                <li>@lang('accounting::lang.cf_guide_what_inv')</li>
                <li>@lang('accounting::lang.cf_guide_what_fin')</li>
                <li>@lang('accounting::lang.cf_guide_what_cash')</li>
            </ul>
        </div>
    </div>

    <div class="alert {{ $isDefaultLike ? 'alert-success' : 'alert-warning' }}">
        <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
            <div>
                <strong>
                    @if($isDefaultLike)
                        @lang('accounting::lang.cf_guide_coa_default_like')
                    @else
                        @lang('accounting::lang.cf_guide_coa_custom')
                    @endif
                </strong>
                <div class="small mt-1">
                    @lang('accounting::lang.cf_guide_coa_match', ['pct' => $matchPct])
                    @if(!empty($fp['missing']))
                        <span class="d-block mt-1">
                            @lang('accounting::lang.cf_guide_coa_missing_sigs'):
                            {{ implode(', ', $fp['missing']) }}
                        </span>
                    @endif
                </div>
                @if(!$isDefaultLike)
                    <div class="small mt-2 fw-semibold">
                        @lang('accounting::lang.cf_guide_coa_custom_note')
                    </div>
                @endif
            </div>
            <div class="small text-nowrap">
                @lang('accounting::lang.cf_guide_mapped_count', ['count' => $guide['mapped_count'] ?? 0])
                <span class="mx-1">·</span>
                @lang('accounting::lang.cf_guide_missing_count', ['count' => $guide['missing_count'] ?? 0])
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('cash-flow.guide.store') }}" id="cfGuideForm">
        @csrf

        <div class="d-flex flex-wrap gap-2 mb-3">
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

        @foreach(($guide['sections'] ?? []) as $section)
            @php
                $secLabel = $locale === 'ar' ? ($section['label_ar'] ?? '') : ($section['label_en'] ?? '');
            @endphp
            <div class="cf-guide-section-card card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold">{{ $secLabel }}</h6>
                    @if(($section['missing_count'] ?? 0) > 0)
                        <span class="badge cf-guide-badge-missing">
                            @lang('accounting::lang.cf_guide_section_missing', ['count' => $section['missing_count']])
                        </span>
                    @endif
                </div>
                <div class="card-body p-0">
                    @foreach(($section['lines'] ?? []) as $line)
                        @php
                            $label = $locale === 'ar' ? $line['label_ar'] : $line['label_en'];
                            $hint = $locale === 'ar' ? $line['hint_ar'] : $line['hint_en'];
                            $selected = $line['saved_account_ids'] !== []
                                ? $line['saved_account_ids']
                                : ($line['suggested_account_ids'] ?? []);
                            $multiple = !empty($line['allow_multiple']);
                            $status = $line['status'] ?? 'missing';
                            $badgeClass = match ($status) {
                                'mapped' => 'cf-guide-badge-mapped',
                                'suggested' => 'cf-guide-badge-suggested',
                                'missing' => 'cf-guide-badge-missing',
                                default => 'cf-guide-badge-locked',
                            };
                            $badgeLabel = match ($status) {
                                'mapped' => __('accounting::lang.cf_guide_status_mapped'),
                                'suggested' => __('accounting::lang.cf_guide_status_suggested'),
                                'missing' => __('accounting::lang.cf_guide_status_missing'),
                                default => __('accounting::lang.cf_guide_status_locked'),
                            };
                            if (empty($line['mappable'])) {
                                $badgeClass = 'cf-guide-badge-locked';
                                $badgeLabel = __('accounting::lang.cf_guide_status_locked');
                            }
                        @endphp
                        <div class="cf-guide-line {{ empty($line['mappable']) ? 'locked' : '' }}">
                            <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start mb-2">
                                <div>
                                    <div class="fw-semibold">{{ $label }}</div>
                                    <div class="cf-guide-formula">{{ $line['formula_label'] ?? '' }}</div>
                                    <div class="cf-guide-hint">{{ $hint }}</div>
                                </div>
                                <span class="badge {{ $badgeClass }}">{{ $badgeLabel }}</span>
                            </div>

                            @if(!empty($line['mappable']))
                                <label class="form-label small mb-1">@lang('accounting::lang.account')</label>
                                <select
                                    class="form-select form-select-sm cf-guide-account-select"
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
                                @if(!empty($line['gl_prefixes']))
                                    <div class="form-text">
                                        @lang('accounting::lang.cf_guide_expected_prefix'):
                                        {{ implode(', ', $line['gl_prefixes']) }}
                                    </div>
                                @endif
                            @else
                                <div class="small text-muted">
                                    @if(($line['locked_reason'] ?? '') === 'pl_net_auto')
                                        @lang('accounting::lang.cf_guide_locked_pl_net')
                                    @else
                                        @lang('accounting::lang.cf_guide_locked_derived')
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="d-flex flex-wrap gap-2 mb-5">
            <button type="submit" name="guide_action" value="save" class="btn btn-primary" @disabled(empty($guide['table_ready']))>
                @lang('accounting::lang.cf_guide_save')
            </button>
            <a href="{{ route('cash-flow') }}" class="btn btn-light">@lang('accounting::lang.cf_guide_back_report')</a>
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
        $('.cf-guide-account-select').each(function () {
            const $el = $(this);
            $el.select2({
                width: '100%',
                allowClear: !$el.prop('multiple'),
                placeholder: @json(__('messages.select')),
                dir: @json(app()->getLocale() === 'ar' ? 'rtl' : 'ltr'),
                dropdownParent: $el.closest('.cf-guide-line').length
                    ? $el.closest('.cf-guide-line')
                    : $(document.body)
            });
        });
    });
</script>
@stop
