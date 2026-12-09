@extends('layouts.app')
@php
    $isRtl = app()->getLocale() === 'ar';
    $readOnly = $readOnly ?? false;
    $useAr = $isRtl;
    $snapshot = $snapshot ?? [];
    $answers = $answers ?? [];
    $summary = $summary ?? ['total' => 0, 'answered' => 0];
    $vr = $visitRoutes ?? [
        'index' => 'franchise.visits.index',
        'update' => 'franchise.visits.update',
        'approve' => 'franchise.visits.approve',
        'custom-lists.store' => 'franchise.visits.custom-lists.store',
        'custom-lists.apply' => 'franchise.visits.custom-lists.apply',
        'custom-lists.destroy' => 'franchise.visits.custom-lists.destroy',
        'custom-items.store' => 'franchise.visits.custom-items.store',
        'custom-items.destroy' => 'franchise.visits.custom-items.destroy',
    ];
    $inspectTitle = $inspectTitle ?? __('franchise::lang.visit_inspect_title');
    $canCustomize = $canCustomize ?? false;
    $unusedLibraryLists = $unusedLibraryLists ?? [];
    $activeTab = $activeTab ?? '';
    $groups = $snapshot['groups'] ?? [];
    $tabExists = false;
    foreach ($groups as $g) {
        if (($g['id'] ?? '') === $activeTab) { $tabExists = true; break; }
    }
    if (! $tabExists) {
        $activeTab = (string) ($groups[0]['id'] ?? '');
    }
    $statusBadge = [
        'draft' => 'badge-light-warning',
        'submitted' => 'badge-light-primary',
        'approved' => 'badge-light-success',
        'cancelled' => 'badge-light-danger',
    ];
@endphp
@section('title', $inspectTitle)

@section('css')
@include('franchise::partials.select2-css')
<style>
    .fv-conduct { --fv-line:#ece7d8; --fv-soft:#fbf8ef; --fv-brand: var(--bs-primary, #e9b71f); --fv-ink:#1e2129; --fv-muted:#7e8299; }
    .fv-sticky {
        position: sticky; top: 0; z-index: 20; background: rgba(251,248,239,.92);
        backdrop-filter: blur(10px); border-bottom: 1px solid var(--fv-line); padding: .85rem 0 1rem;
    }
    .fv-meta { display:flex; flex-wrap:wrap; gap:.5rem 1.25rem; color:var(--fv-muted); font-size:.85rem; }
    .fv-progress-track { height:8px; border-radius:99px; background:#efe8d4; overflow:hidden; }
    .fv-progress-bar { height:100%; background: var(--fv-brand); width:0; transition: width .2s ease; }
    .fv-nav { display:flex; gap:.45rem; overflow-x:auto; padding:.15rem 0 0; scrollbar-width:thin; }
    .fv-nav button {
        border:1px solid var(--fv-line); background:#fff; border-radius:999px; padding:.4rem .85rem;
        white-space:nowrap; font-weight:600; font-size:.8rem; color:#3f4254;
    }
    .fv-nav button.is-active { background: var(--fv-brand); border-color: transparent; color: var(--bs-primary-inverse, #1e2129); }
    .fv-nav button { display:inline-flex; align-items:center; gap:.4rem; }
    .fv-tab-count {
        display:none; min-width:1.25rem; height:1.25rem; padding:0 .35rem; border-radius:999px;
        background:#f1416c; color:#fff; font-size:.7rem; font-weight:800; line-height:1.25rem; text-align:center;
    }
    .fv-tab-count.is-on { display:inline-block; }
    .fv-nav button.is-active .fv-tab-count { background:#fff; color:#f1416c; }
    .fv-group { display:none; }
    .fv-group.is-active { display:block; margin-top:1.25rem; }
    .fv-list { border:1px solid var(--fv-line); border-radius:1.1rem; background:#fff; margin-bottom:1rem; overflow:hidden; }
    .fv-list > h3 { margin:0; padding:1rem 1.15rem; background:var(--fv-soft); border-bottom:1px solid var(--fv-line); font-size:1.05rem; }
    .fv-item { padding:1rem 1.15rem; border-bottom:1px solid #f3eee0; }
    .fv-item:last-child { border-bottom:0; }
    .fv-item.is-open { background:#fffaf0; }
    .fv-item.is-gap-unanswered { border-inline-start: 3px solid #f1416c; background:#fff8f9; }
    .fv-item.is-gap-note { border-inline-start: 3px solid #ffc700; background:#fffced; }
    .fv-item.is-flash { outline: 2px solid var(--fv-brand); outline-offset: -2px; }
    .fv-item.is-critical .fv-label { }
    .fv-item-head { display:flex; align-items:flex-start; gap:.75rem; }
    .fv-check {
        width:1.35rem; height:1.35rem; flex:0 0 1.35rem; margin-top:.15rem; accent-color: var(--fv-brand);
        transform: scale(1.15);
    }
    .fv-label { font-weight:600; color:var(--fv-ink); line-height:1.55; }
    .fv-chips { display:flex; flex-wrap:wrap; gap:.4rem; margin-top:.7rem; }
    .fv-chip {
        border:1px solid var(--fv-line); background:#fff; border-radius:999px; padding:.28rem .7rem;
        font-size:.75rem; font-weight:700; color:#5e6278; cursor:pointer;
    }
    .fv-chip[data-result="follow_up"].is-on { background:#fff5f8; border-color:#f1416c; color:#f1416c; }
    .fv-chip[data-result="na"].is-on { background:#f4f6fa; border-color:#a1a5b7; color:#5e6278; }
    .fv-chip[data-result="unverified"].is-on { background:#fff8dd; border-color:#ffc700; color:#c59a00; }
    .fv-notes { display:none; margin-top:.7rem; }
    .fv-notes.is-on { display:block; }
    .fv-badge-crit { font-size:.65rem; }
    .fv-actions { position:sticky; bottom:0; z-index:15; background:#fff; border-top:1px solid var(--fv-line); padding:.85rem 0; }
    .fv-modal {
        position:fixed; inset:0; z-index:1050; display:none; align-items:center; justify-content:center;
        background: rgba(30,33,41,.45); padding:1.25rem;
    }
    .fv-modal.is-open { display:flex; }
    .fv-modal-card {
        width:min(560px, 100%); max-height:min(80vh, 640px); overflow:auto; background:#fff;
        border-radius:1.15rem; border:1px solid var(--fv-line); box-shadow:0 24px 60px rgba(30,33,41,.18);
        padding:1.25rem 1.35rem 1.1rem;
    }
    .fv-gap-row {
        display:flex; align-items:flex-start; justify-content:space-between; gap:.75rem;
        border:1px solid var(--fv-line); border-radius:.85rem; padding:.75rem .9rem; cursor:pointer; background:#fff;
    }
    .fv-gap-row[data-kind="unanswered"] { border-color:#f9c5d1; background:#fff8f9; }
    .fv-gap-row[data-kind="note"] { border-color:#ffe08a; background:#fffced; }
    .fv-gap-kind {
        flex:0 0 auto; font-size:.72rem; font-weight:800; border-radius:999px; padding:.2rem .55rem; white-space:nowrap;
    }
    .fv-gap-kind.is-unanswered { background:#f1416c; color:#fff; }
    .fv-gap-kind.is-note { background:#ffc700; color:#1e2129; }
    .fv-gap-group { font-size:.75rem; font-weight:700; color:var(--fv-muted); margin: .9rem 0 .45rem; }
    .fv-nav-add {
        border:1px dashed var(--fv-brand) !important; background:#fffdf3 !important; color:#7a5b00 !important;
    }
    .fv-nav-add.is-active, .fv-nav-add:hover { background: var(--fv-brand) !important; color: var(--bs-primary-inverse, #1e2129) !important; border-style:solid !important; }
    .fv-list-head { display:flex; align-items:flex-start; justify-content:space-between; gap:.75rem; padding:1rem 1.15rem; background:var(--fv-soft); border-bottom:1px solid var(--fv-line); }
    .fv-list-head h3 { margin:0; padding:0; background:transparent; border:0; font-size:1.05rem; }
    .fv-custom-tools { display:flex; flex-wrap:wrap; gap:.4rem; align-items:center; }
    .fv-item-remove { flex:0 0 auto; margin-top:.1rem; border:0; background:transparent; color:#a1a5b7; padding:.15rem; }
    .fv-item-remove:hover { color:#f1416c; }
    .fv-add-item { padding: .85rem 1.15rem 1.1rem; background:#fffdf6; border-top:1px dashed var(--fv-line); }
    .fv-modal-card.fv-modal-wide { width:min(720px, 100%); max-height:min(88vh, 760px); }
    .fv-custom-row { display:grid; grid-template-columns: 1fr 1fr auto auto auto; gap:.45rem; align-items:center; margin-bottom:.45rem; }
    .fv-custom-row input[type="text"] { min-width:0; }
    .fv-flag { display:flex; align-items:center; gap:.25rem; font-size:.72rem; font-weight:700; color:#5e6278; white-space:nowrap; }
    @media (max-width: 768px) {
        .fv-custom-row { grid-template-columns: 1fr; }
    }
    @media print {
        .fv-sticky .fv-nav, .fv-actions, .btn { display:none !important; }
        .fv-group { display:block !important; }
    }
</style>
@endsection

@section('content')
<div class="container-fluid py-3 fv-conduct franchise-select2-scope" dir="{{ $isRtl ? 'rtl' : 'ltr' }}" id="fvConduct">
    @if (session('success')) <div class="alert alert-success mb-5">{{ session('success') }}</div> @endif
    @if (session('error')) <div class="alert alert-danger mb-5">{{ session('error') }}</div> @endif
    @if ($errors->any())
        <div class="alert alert-danger mb-5">{{ $errors->first() }}</div>
    @endif

    <div class="fv-sticky">
        <div class="d-flex flex-wrap justify-content-between gap-3 mb-3">
            <div>
                <h1 class="fs-2 fw-bolder text-gray-900 mb-1">
                    {{ $inspectTitle }}
                </h1>
                <div class="fv-meta">
                    <span>{{ $visit->company->name_ar ?? '—' }}</span>
                    <span>{{ $visit->establishment->name ?? '—' }}</span>
                    <span>{{ optional($visit->visited_at)->format('Y-m-d H:i') }}</span>
                    <span class="badge {{ $statusBadge[$visit->status] ?? 'badge-light' }}">{{ __('franchise::lang.visit_status_'.$visit->status) }}</span>
                </div>
            </div>
            <div class="text-end min-w-125px">
                <div class="fw-bold fs-5" id="fvProgressLabel">{{ __('franchise::lang.visit_progress', ['answered' => $summary['answered'] ?? 0, 'total' => $summary['total'] ?? 0]) }}</div>
                <div class="fv-progress-track mt-2" style="width:160px; margin-inline-start:auto;">
                    <div class="fv-progress-bar" id="fvProgressBar"></div>
                </div>
            </div>
        </div>
        <div class="fv-nav" id="fvNav" role="tablist" aria-label="{{ __('franchise::lang.visit_section_nav') }}">
            @foreach ($groups as $group)
                <button type="button" data-group="{{ $group['id'] }}" class="{{ ($group['id'] ?? '') === $activeTab ? 'is-active' : '' }}">
                    {{ $useAr ? $group['title_ar'] : $group['title_en'] }}
                    <span class="fv-tab-count" data-count-for="{{ $group['id'] }}">0</span>
                </button>
            @endforeach
            @if ($canCustomize)
                <button type="button" class="fv-nav-add" id="fvCustomOpen">+ {{ __('franchise::lang.visit_custom_tab_add') }}</button>
            @endif
        </div>
    </div>

    @if (!empty($openItems))
        <div class="alert alert-warning mt-5">
            <div class="fw-bold mb-2">{{ __('franchise::lang.visit_open_followups') }}</div>
            <ul class="mb-0">
                @foreach ($openItems as $open)
                    <li>{{ $useAr ? $open->label_ar : $open->label_en }} @if($open->is_critical)<span class="badge badge-light-danger">{{ __('franchise::lang.visit_critical') }}</span>@endif</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="post" action="{{ $readOnly ? '' : route($vr['update'], $visit->id) }}" id="fvForm">
        @unless($readOnly)
            @csrf
            @method('PUT')
            <input type="hidden" name="action" id="fvAction" value="save">
        @endunless

        @foreach ($groups as $group)
            <div class="fv-group {{ ($group['id'] ?? '') === $activeTab ? 'is-active' : '' }}" data-group="{{ $group['id'] }}">
                @foreach (($group['lists'] ?? []) as $list)
                    @php
                        $isCustomList = !empty($list['custom']);
                        $listFormId = preg_replace('/[^A-Za-z0-9_]/', '_', (string) $list['id']);
                    @endphp
                    <section class="fv-list">
                        <div class="fv-list-head">
                            <h3>
                                @if (!empty($list['letter'])) <span class="text-primary">{{ $list['letter'] }}</span> · @endif
                                {{ $useAr ? $list['title_ar'] : $list['title_en'] }}
                                @if ($isCustomList)
                                    <span class="badge badge-light-primary fv-badge-crit">{{ __('franchise::lang.visit_custom_badge') }}</span>
                                @endif
                            </h3>
                            @if ($canCustomize && $isCustomList)
                                <button type="submit" class="btn btn-sm btn-light-danger" form="fvRmList-{{ $list['id'] }}" data-confirm="{{ __('franchise::lang.visit_custom_remove_list_confirm') }}">
                                    {{ __('franchise::lang.visit_custom_remove_list') }}
                                </button>
                            @endif
                        </div>
                        @foreach (($list['items'] ?? []) as $item)
                            @php
                                $key = $item['key'];
                                $ans = $answers[$key] ?? ['result' => null, 'notes' => null];
                                $result = $ans['result'] ?? '';
                                $notes = $ans['notes'] ?? '';
                                $needsNote = in_array($result, ['follow_up','unverified'], true) || (!empty($item['requires_note']) && $result === 'pass');
                                $isCustomItem = !empty($item['custom']) || \Modules\Franchise\Support\FranchiseVisitChecklistCatalog::isCustomItemKey((string) $key);
                            @endphp
                            <div class="fv-item {{ $result === 'follow_up' ? 'is-open' : '' }}"
                                 data-item="{{ $key }}"
                                 data-group="{{ $group['id'] }}"
                                 data-group-title="{{ $useAr ? $group['title_ar'] : $group['title_en'] }}"
                                 data-label="{{ $useAr ? $item['label_ar'] : $item['label_en'] }}"
                                 data-requires-note="{{ !empty($item['requires_note']) ? '1' : '0' }}">
                                <div class="fv-item-head">
                                    <input type="checkbox" class="fv-check" {{ $readOnly ? 'disabled' : '' }} {{ $result === 'pass' ? 'checked' : '' }} aria-label="{{ __('franchise::lang.visit_result_pass') }}">
                                    <div class="flex-grow-1">
                                        <div class="fv-label">
                                            {{ $useAr ? $item['label_ar'] : $item['label_en'] }}
                                            @if (!empty($item['critical']))
                                                <span class="badge badge-light-danger fv-badge-crit">{{ __('franchise::lang.visit_critical') }}</span>
                                            @endif
                                            @if ($isCustomItem && ! $isCustomList)
                                                <span class="badge badge-light-primary fv-badge-crit">{{ __('franchise::lang.visit_custom_badge') }}</span>
                                            @endif
                                        </div>
                                        <div class="fv-chips">
                                            @foreach (['follow_up' => 'visit_result_follow_up', 'na' => 'visit_result_na', 'unverified' => 'visit_result_unverified'] as $code => $langKey)
                                                <button type="button" class="fv-chip {{ $result === $code ? 'is-on' : '' }}" data-result="{{ $code }}" {{ $readOnly ? 'disabled' : '' }}>
                                                    {{ __("franchise::lang.$langKey") }}
                                                </button>
                                            @endforeach
                                        </div>
                                        <input type="hidden" name="items[{{ $key }}][result]" class="fv-result" value="{{ $result }}">
                                        <div class="fv-notes {{ $needsNote ? 'is-on' : '' }}">
                                            <label class="form-label fs-8 fw-bold">{{ __('franchise::lang.visit_notes') }}@if($needsNote) <span class="text-danger">*</span>@endif</label>
                                            <textarea name="items[{{ $key }}][notes]" class="form-control" rows="2" {{ $readOnly ? 'readonly' : '' }}>{{ $notes }}</textarea>
                                        </div>
                                    </div>
                                    @if ($canCustomize && $isCustomItem)
                                        <button type="submit" class="fv-item-remove" form="fvRmItem-{{ $key }}" title="{{ __('franchise::lang.visit_custom_remove_item') }}" aria-label="{{ __('franchise::lang.visit_custom_remove_item') }}">
                                            <i class="ki-outline ki-cross fs-3"></i>
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                        @if ($canCustomize)
                            <div class="fv-add-item">
                                <div class="fs-8 fw-bold text-muted mb-2">{{ __('franchise::lang.visit_custom_quick_item') }}</div>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <input type="text" class="form-control form-control-sm" form="fvAddItem-{{ $listFormId }}" name="label_ar" required minlength="3" maxlength="400" placeholder="{{ __('franchise::lang.visit_custom_item_ph') }}" style="min-width:220px; flex:1;">
                                    <label class="fv-flag"><input type="checkbox" form="fvAddItem-{{ $listFormId }}" name="is_critical" value="1"> {{ __('franchise::lang.visit_critical') }}</label>
                                    <label class="fv-flag"><input type="checkbox" form="fvAddItem-{{ $listFormId }}" name="requires_note" value="1"> {{ __('franchise::lang.visit_notes_required') }}</label>
                                    <label class="fv-flag">
                                        <input type="hidden" form="fvAddItem-{{ $listFormId }}" name="save_to_library" value="0">
                                        <input type="checkbox" form="fvAddItem-{{ $listFormId }}" name="save_to_library" value="1" checked>
                                        {{ __('franchise::lang.visit_custom_keep_on_list') }}
                                    </label>
                                    <button type="submit" class="btn btn-sm btn-light-primary" form="fvAddItem-{{ $listFormId }}">{{ __('franchise::lang.visit_custom_add_item') }}</button>
                                </div>
                            </div>
                        @endif
                    </section>
                @endforeach
            </div>
        @endforeach

        <div class="fv-list mt-5">
            <h3>{{ __('franchise::lang.visit_supervisor_notes') }}</h3>
            <div class="p-5">
                <textarea name="supervisor_notes" class="form-control" rows="3" {{ $readOnly ? 'readonly' : '' }}>{{ $visit->supervisor_notes }}</textarea>
            </div>
        </div>

        <div class="fv-actions d-flex flex-wrap justify-content-between gap-3">
            <a href="{{ route($vr['index']) }}" class="btn btn-light">{{ __('franchise::lang.visit_back_list') }}</a>
            <div class="d-flex flex-wrap gap-2">
                @unless($readOnly)
                    <button type="button" class="btn btn-light" id="fvMarkPass">{{ __('franchise::lang.visit_mark_all_pass') }}</button>
                    <button type="submit" class="btn btn-light-primary" id="fvSave">{{ __('franchise::lang.visit_save_draft') }}</button>
                    <button type="submit" class="btn btn-primary" id="fvSubmit">{{ __('franchise::lang.visit_submit') }}</button>
                @endunless
            </div>
        </div>
    </form>
    @if (!empty($canApprove))
        <form method="post" action="{{ route($vr['approve'], $visit->id) }}" class="fv-actions d-flex justify-content-end">
            @csrf
            <button class="btn btn-primary">{{ __('franchise::lang.visit_approve_report') }}</button>
        </form>
    @endif

    @unless($readOnly)
    <div class="fv-modal" id="fvGapModal" role="dialog" aria-modal="true" aria-labelledby="fvGapTitle">
        <div class="fv-modal-card">
            <h2 class="fs-4 fw-bolder mb-1" id="fvGapTitle">{{ __('franchise::lang.visit_gap_title') }}</h2>
            <p class="text-muted fs-7 mb-5" id="fvGapLead"></p>
            <div id="fvGapList" class="d-flex flex-column gap-2"></div>
            <div class="d-flex justify-content-end mt-6">
                <button type="button" class="btn btn-primary" id="fvGapClose">{{ __('franchise::lang.visit_gap_close') }}</button>
            </div>
        </div>
    </div>
    @endunless

    @if ($canCustomize)
        @foreach ($groups as $group)
            @foreach (($group['lists'] ?? []) as $list)
                @php $listFormId = preg_replace('/[^A-Za-z0-9_]/', '_', (string) $list['id']); @endphp
                @if (!empty($list['custom']))
                    <form id="fvRmList-{{ $list['id'] }}" method="post" action="{{ route($vr['custom-lists.destroy'], [$visit->id, $list['id']]) }}" class="d-none">
                        @csrf
                        @method('DELETE')
                    </form>
                @endif
                <form id="fvAddItem-{{ $listFormId }}" method="post" action="{{ route($vr['custom-items.store'], [$visit->id, $list['id']]) }}" class="d-none">
                    @csrf
                </form>
                @foreach (($list['items'] ?? []) as $item)
                    @if (!empty($item['custom']) || \Modules\Franchise\Support\FranchiseVisitChecklistCatalog::isCustomItemKey((string) ($item['key'] ?? '')))
                        <form id="fvRmItem-{{ $item['key'] }}" method="post" action="{{ route($vr['custom-items.destroy'], [$visit->id, $item['key']]) }}" class="d-none">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="tab" value="{{ $group['id'] }}">
                        </form>
                    @endif
                @endforeach
            @endforeach
        @endforeach

        <div class="fv-modal" id="fvCustomModal" role="dialog" aria-modal="true" aria-labelledby="fvCustomTitle">
            <div class="fv-modal-card fv-modal-wide">
                <h2 class="fs-4 fw-bolder mb-1" id="fvCustomTitle">{{ __('franchise::lang.visit_custom_modal_title') }}</h2>
                <p class="text-muted fs-7 mb-5">{{ __('franchise::lang.visit_custom_modal_lead') }}</p>

                @if (count($unusedLibraryLists))
                    <form method="post" action="{{ route($vr['custom-lists.apply'], $visit->id) }}" class="mb-8 p-4" style="background:#fbf8ef; border-radius:.9rem; border:1px solid #ece7d8;">
                        @csrf
                        <div class="fw-bold fs-7 mb-3">{{ __('franchise::lang.visit_custom_library') }}</div>
                        <div class="d-flex flex-wrap gap-2">
                            <select name="library_id" class="form-select form-select-sm js-franchise-select2" required style="max-width:360px;">
                                <option value="">{{ __('franchise::lang.visit_custom_library_pick') }}</option>
                                @foreach ($unusedLibraryLists as $lib)
                                    <option value="{{ $lib->id }}">{{ $useAr ? $lib->title_ar : ($lib->title_en ?: $lib->title_ar) }} ({{ $lib->items->count() }})</option>
                                @endforeach
                            </select>
                            <button class="btn btn-sm btn-light-primary">{{ __('franchise::lang.visit_custom_library_apply') }}</button>
                        </div>
                    </form>
                @endif

                <form method="post" action="{{ route($vr['custom-lists.store'], $visit->id) }}" id="fvCustomListForm">
                    @csrf
                    <div class="row g-4 mb-5">
                        <div class="col-md-6">
                            <label class="form-label fw-bold required">{{ __('franchise::lang.visit_custom_title_ar') }}</label>
                            <input type="text" name="title_ar" class="form-control" required minlength="3" maxlength="180" placeholder="{{ __('franchise::lang.visit_custom_title_ar_ph') }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">{{ __('franchise::lang.visit_custom_title_en') }}</label>
                            <input type="text" name="title_en" class="form-control" maxlength="180">
                        </div>
                    </div>
                    <label class="form-check form-check-custom form-check-sm mb-6">
                        <input class="form-check-input" type="checkbox" name="save_to_library" value="1" checked>
                        <span class="form-check-label fs-7">{{ __('franchise::lang.visit_custom_save_library') }}</span>
                    </label>
                    <div class="fw-bold fs-7 mb-3">{{ __('franchise::lang.visit_custom_items_heading') }}</div>
                    <div id="fvCustomRows"></div>
                    <button type="button" class="btn btn-sm btn-light mb-6" id="fvCustomAddRow">{{ __('franchise::lang.visit_custom_add_item_row') }}</button>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-light" id="fvCustomClose">{{ __('franchise::lang.visit_custom_cancel') }}</button>
                        <button type="submit" class="btn btn-primary">{{ __('franchise::lang.visit_custom_save') }}</button>
                    </div>
                </form>
            </div>
        </div>
        <template id="fvCustomRowTpl">
            <div class="fv-custom-row">
                <input type="text" name="items[__i__][label_ar]" class="form-control form-control-sm" required minlength="3" maxlength="400" placeholder="{{ __('franchise::lang.visit_custom_item_ph') }}">
                <input type="text" name="items[__i__][label_en]" class="form-control form-control-sm" maxlength="400" placeholder="{{ __('franchise::lang.visit_custom_item_en_ph') }}">
                <label class="fv-flag"><input type="checkbox" name="items[__i__][is_critical]" value="1"> {{ __('franchise::lang.visit_critical') }}</label>
                <label class="fv-flag"><input type="checkbox" name="items[__i__][requires_note]" value="1"> {{ __('franchise::lang.visit_notes_required') }}</label>
                <button type="button" class="btn btn-sm btn-light fv-custom-del-row" aria-label="{{ __('franchise::lang.delete') }}">&times;</button>
            </div>
        </template>
    @endif
</div>
@endsection

@section('script')
@include('franchise::partials.select2-js')
<script>
    if (window.MyBeeFranchiseSelect2) window.MyBeeFranchiseSelect2.initAll();
</script>
@unless($readOnly)
<script>
(function () {
    const form = document.getElementById('fvForm');
    const action = document.getElementById('fvAction');
    const bar = document.getElementById('fvProgressBar');
    const label = document.getElementById('fvProgressLabel');
    const modal = document.getElementById('fvGapModal');
    const gapList = document.getElementById('fvGapList');
    const gapLead = document.getElementById('fvGapLead');
    const totalTpl = @json(__('franchise::lang.visit_progress', ['answered' => '__A__', 'total' => '__T__']));
    const i18n = {
        unanswered: @json(__('franchise::lang.visit_gap_unanswered')),
        note: @json(__('franchise::lang.visit_gap_note')),
        incomplete: @json(__('franchise::lang.visit_incomplete')),
    };

    function needsNote(item, result) {
        if (result === 'follow_up' || result === 'unverified') return true;
        return item.dataset.requiresNote === '1' && result === 'pass';
    }

    function itemGap(item) {
        const result = item.querySelector('.fv-result').value;
        const notes = ((item.querySelector('.fv-notes textarea') || {}).value || '').trim();
        if (!result) return 'unanswered';
        if (needsNote(item, result) && !notes) return 'note';
        return null;
    }

    function collectGaps() {
        return Array.from(document.querySelectorAll('.fv-item')).map(function (item) {
            const kind = itemGap(item);
            if (!kind) return null;
            return {
                item: item,
                key: item.dataset.item,
                group: item.dataset.group,
                groupTitle: item.dataset.groupTitle,
                label: item.dataset.label,
                kind: kind,
            };
        }).filter(Boolean);
    }

    function setResult(item, result) {
        item.querySelector('.fv-result').value = result || '';
        item.querySelector('.fv-check').checked = result === 'pass';
        item.querySelectorAll('.fv-chip').forEach(function (chip) {
            chip.classList.toggle('is-on', chip.dataset.result === result);
        });
        const notes = item.querySelector('.fv-notes');
        notes.classList.toggle('is-on', needsNote(item, result));
        item.classList.toggle('is-open', result === 'follow_up' || result === 'unverified');
        refreshProgress();
    }

    function refreshProgress() {
        const items = Array.from(document.querySelectorAll('.fv-item'));
        const answered = items.filter(el => el.querySelector('.fv-result').value).length;
        const total = items.length;
        bar.style.width = (total ? Math.round(answered * 100 / total) : 0) + '%';
        label.textContent = totalTpl.replace('__A__', answered).replace('__T__', total);

        const counts = {};
        items.forEach(function (item) {
            const kind = itemGap(item);
            item.classList.toggle('is-gap-unanswered', kind === 'unanswered');
            item.classList.toggle('is-gap-note', kind === 'note');
            if (kind) {
                counts[item.dataset.group] = (counts[item.dataset.group] || 0) + 1;
            }
        });
        document.querySelectorAll('.fv-tab-count').forEach(function (badge) {
            const n = counts[badge.dataset.countFor] || 0;
            badge.textContent = n;
            badge.classList.toggle('is-on', n > 0);
        });
    }

    function openTab(groupId) {
        document.querySelectorAll('#fvNav button').forEach(b => b.classList.toggle('is-active', b.dataset.group === groupId));
        document.querySelectorAll('.fv-group').forEach(g => g.classList.toggle('is-active', g.dataset.group === groupId));
    }

    function closeModal() {
        modal.classList.remove('is-open');
    }

    function showGaps(gaps) {
        gapLead.textContent = i18n.incomplete + ' (' + gaps.length + ')';
        let lastGroup = '';
        gapList.innerHTML = '';
        gaps.forEach(function (gap) {
            if (gap.groupTitle !== lastGroup) {
                lastGroup = gap.groupTitle;
                const h = document.createElement('div');
                h.className = 'fv-gap-group';
                h.textContent = gap.groupTitle;
                gapList.appendChild(h);
            }
            const row = document.createElement('button');
            row.type = 'button';
            row.className = 'fv-gap-row';
            row.dataset.kind = gap.kind;
            row.dataset.key = gap.key;
            const text = document.createElement('span');
            text.className = 'fw-semibold text-start flex-grow-1';
            text.textContent = gap.label;
            const kind = document.createElement('span');
            kind.className = 'fv-gap-kind is-' + gap.kind;
            kind.textContent = gap.kind === 'note' ? i18n.note : i18n.unanswered;
            row.appendChild(text);
            row.appendChild(kind);
            row.addEventListener('click', function () {
                closeModal();
                openTab(gap.group);
                gap.item.scrollIntoView({ behavior: 'smooth', block: 'center' });
                gap.item.classList.add('is-flash');
                setTimeout(function () { gap.item.classList.remove('is-flash'); }, 1600);
            });
            gapList.appendChild(row);
        });
        modal.classList.add('is-open');
    }

    document.querySelectorAll('.fv-item').forEach(function (item) {
        item.querySelector('.fv-check').addEventListener('change', function (e) {
            setResult(item, e.target.checked ? 'pass' : '');
        });
        item.querySelectorAll('.fv-chip').forEach(function (chip) {
            chip.addEventListener('click', function () {
                const current = item.querySelector('.fv-result').value;
                setResult(item, current === chip.dataset.result ? '' : chip.dataset.result);
            });
        });
        const ta = item.querySelector('.fv-notes textarea');
        if (ta) ta.addEventListener('input', refreshProgress);
    });

    document.getElementById('fvNav').addEventListener('click', function (e) {
        const btn = e.target.closest('button[data-group]');
        if (!btn) return;
        openTab(btn.dataset.group);
    });

    document.getElementById('fvMarkPass').addEventListener('click', function () {
        document.querySelectorAll('.fv-group.is-active .fv-item').forEach(function (item) {
            if (!item.querySelector('.fv-result').value) setResult(item, 'pass');
        });
    });

    document.getElementById('fvSave').addEventListener('click', function () { action.value = 'save'; });
    document.getElementById('fvSubmit').addEventListener('click', function () { action.value = 'submit'; });
    document.getElementById('fvGapClose').addEventListener('click', closeModal);
    modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });

    form.addEventListener('submit', function (e) {
        if (action.value !== 'submit') return;
        const gaps = collectGaps();
        if (gaps.length) {
            e.preventDefault();
            showGaps(gaps);
        }
    });

    document.querySelectorAll('form[id^="fvRmList-"]').forEach(function (rm) {
        rm.addEventListener('submit', function (e) {
            const btn = document.querySelector('button[form="' + rm.id + '"]');
            const msg = btn && btn.getAttribute('data-confirm');
            if (msg && !window.confirm(msg)) e.preventDefault();
        });
    });

    const customModal = document.getElementById('fvCustomModal');
    const customOpen = document.getElementById('fvCustomOpen');
    const customClose = document.getElementById('fvCustomClose');
    const customRows = document.getElementById('fvCustomRows');
    const customTpl = document.getElementById('fvCustomRowTpl');
    let customIdx = 0;
    function addCustomRow() {
        if (!customTpl || !customRows) return;
        const html = customTpl.innerHTML.replaceAll('__i__', String(customIdx++));
        const wrap = document.createElement('div');
        wrap.innerHTML = html;
        const row = wrap.firstElementChild;
        row.querySelector('.fv-custom-del-row').addEventListener('click', function () {
            if (customRows.children.length <= 1) return;
            row.remove();
        });
        customRows.appendChild(row);
    }
    function openCustom() {
        if (!customModal) return;
        if (customRows && !customRows.children.length) addCustomRow();
        customModal.classList.add('is-open');
        const lib = customModal.querySelector('select[name="library_id"]');
        if (lib && window.MyBeeFranchiseSelect2) window.MyBeeFranchiseSelect2.refresh(lib);
        const first = customModal.querySelector('input[name="title_ar"]');
        if (first) first.focus();
    }
    function closeCustom() {
        if (customModal) customModal.classList.remove('is-open');
    }
    if (customOpen) customOpen.addEventListener('click', openCustom);
    if (customClose) customClose.addEventListener('click', closeCustom);
    const addRowBtn = document.getElementById('fvCustomAddRow');
    if (addRowBtn) addRowBtn.addEventListener('click', addCustomRow);
    if (customModal) customModal.addEventListener('click', function (e) { if (e.target === customModal) closeCustom(); });
    @if ($errors->has('title_ar') || $errors->has('items') || $errors->has('items.0.label_ar'))
    openCustom();
    @endif

    refreshProgress();
})();
</script>
@endunless
@endsection
