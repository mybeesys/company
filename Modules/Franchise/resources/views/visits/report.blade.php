@extends('layouts.app')
@php
    $isRtl = app()->getLocale() === 'ar';
    $useAr = $isRtl;
    $vr = $visitRoutes ?? ['index' => 'franchise.visits.index', 'approve' => 'franchise.visits.approve'];
    $reportTitle = $reportTitle ?? __('franchise::lang.visit_report_title');
    $isFranchisee = $isFranchisee ?? false;
    $summary = $summary ?? [];
    $issues = $issues ?? collect();
    $passed = $passed ?? collect();
    $notApplicable = $notApplicable ?? collect();
    $statusBadge = [
        'draft' => 'fv-st fv-st-draft',
        'submitted' => 'fv-st fv-st-submitted',
        'approved' => 'fv-st fv-st-approved',
        'cancelled' => 'fv-st fv-st-cancelled',
    ];
    $listTitles = [];
    foreach (($snapshot['groups'] ?? []) as $group) {
        foreach (($group['lists'] ?? []) as $list) {
            $listTitles[$list['id']] = $useAr ? $list['title_ar'] : $list['title_en'];
        }
    }
    $issuesByList = $issues->groupBy('list_id');
    $passCount = (int) ($summary['pass'] ?? 0);
    $followCount = (int) ($summary['follow_up'] ?? 0);
    $unverifiedCount = (int) ($summary['unverified'] ?? 0);
    $criticalCount = (int) ($summary['critical_open'] ?? 0);
    $naCount = (int) ($summary['na'] ?? $notApplicable->count());
    $totalCount = (int) ($summary['total'] ?? 0);
    $applicable = max(0, $totalCount - $naCount);
    $matchRate = $applicable > 0 ? (int) round(($passCount / $applicable) * 100) : 0;
    $branchName = $visit->establishment->name ?? '—';
    $companyName = $useAr
        ? ($visit->company->name_ar ?? $visit->company->name_en ?? '—')
        : ($visit->company->name_en ?? $visit->company->name_ar ?? '—');
    $supervisorName = $visit->supervisor->name ?? $visit->supervisor->user_name ?? '—';
    $visitedAt = optional($visit->visited_at)->format('Y-m-d H:i') ?: '—';
@endphp
@section('title', $reportTitle)

@section('css')
<style>
    .fv-report {
        --fv-line: #ece7d8;
        --fv-soft: #fbf8ef;
        --fv-brand: var(--bs-primary, #e9b71f);
        --fv-ink: #1e2129;
        --fv-muted: #7e8299;
        --fv-danger: #f1416c;
        --fv-warn: #c59a00;
    }
    .fv-report .fv-doc {
        border: 1px solid var(--fv-line);
        border-radius: .85rem;
        background: #fff;
        overflow: hidden;
        box-shadow: 0 8px 20px rgba(30, 33, 41, .04);
    }
    .fv-report .fv-head {
        padding: .9rem 1.05rem .75rem;
        background:
            radial-gradient(640px 140px at 100% -40%, color-mix(in srgb, var(--fv-brand) 16%, transparent), transparent 62%),
            linear-gradient(180deg, #fff 0%, var(--fv-soft) 100%);
        border-bottom: 1px solid var(--fv-line);
    }
    .fv-report .fv-kicker {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .4rem .7rem;
        color: var(--fv-muted);
        font-size: .72rem;
        font-weight: 700;
        margin-bottom: .2rem;
    }
    .fv-report .fv-kicker .ref { color: var(--fv-ink); }
    .fv-report h1 {
        margin: 0;
        font-size: 1.15rem;
        font-weight: 800;
        color: var(--fv-ink);
        line-height: 1.35;
    }
    .fv-report .fv-sub {
        margin: .2rem 0 0;
        color: var(--fv-muted);
        font-size: .8rem;
        font-weight: 600;
    }
    .fv-st {
        display: inline-flex;
        align-items: center;
        border-radius: .4rem;
        padding: .12rem .5rem;
        font-size: .7rem;
        font-weight: 800;
        line-height: 1.4;
    }
    .fv-st-draft { background: #fff8dd; color: #c59a00; }
    .fv-st-submitted { background: #eef3ff; color: #3e5ed8; }
    .fv-st-approved { background: #e8fff3; color: #17c653; }
    .fv-st-cancelled { background: #fff5f8; color: #f1416c; }
    .fv-report .fv-meta {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: .55rem .85rem;
        margin-top: .75rem;
    }
    .fv-report .fv-meta dt {
        margin: 0;
        color: var(--fv-muted);
        font-size: .68rem;
        font-weight: 700;
    }
    .fv-report .fv-meta dd {
        margin: .1rem 0 0;
        color: var(--fv-ink);
        font-size: .82rem;
        font-weight: 700;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .fv-report .fv-strip {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        border-top: 1px solid var(--fv-line);
        background: #fff;
    }
    .fv-report .fv-stat {
        padding: .55rem .7rem;
        border-inline-end: 1px solid var(--fv-line);
        min-width: 0;
    }
    .fv-report .fv-stat:last-child { border-inline-end: 0; }
    .fv-report .fv-stat .n {
        font-size: 1.05rem;
        font-weight: 800;
        line-height: 1.1;
        color: var(--fv-ink);
    }
    .fv-report .fv-stat .l {
        margin-top: .12rem;
        color: var(--fv-muted);
        font-size: .68rem;
        font-weight: 700;
    }
    .fv-report .fv-stat.is-follow .n { color: var(--fv-danger); }
    .fv-report .fv-stat.is-unverified .n { color: var(--fv-warn); }
    .fv-report .fv-stat.is-ok .n { color: #17c653; }
    .fv-report .fv-body { padding: .85rem 1.05rem 1rem; }
    .fv-report .fv-sec {
        margin: 0 0 .85rem;
        font-size: .82rem;
        font-weight: 800;
        color: var(--fv-ink);
    }
    .fv-report .fv-hint {
        margin: -.45rem 0 .7rem;
        color: var(--fv-muted);
        font-size: .78rem;
        font-weight: 600;
    }
    .fv-report .fv-table { width: 100%; margin: 0; }
    .fv-report .fv-table th,
    .fv-report .fv-table td {
        padding: .45rem .55rem;
        border-bottom: 1px solid #f3eee0;
        vertical-align: top;
        font-size: .8rem;
    }
    .fv-report .fv-table thead th {
        background: var(--fv-soft);
        color: var(--fv-muted);
        font-size: .68rem;
        font-weight: 800;
        white-space: nowrap;
    }
    .fv-report .fv-table tbody tr:last-child td { border-bottom: 0; }
    .fv-report .fv-table tr.is-follow { background: #fffafb; }
    .fv-report .fv-table tr.is-unverified { background: #fffcf3; }
    .fv-report .fv-table tr.is-crit td:first-child { box-shadow: inset 3px 0 0 var(--fv-danger); }
    [dir="rtl"] .fv-report .fv-table tr.is-crit td:first-child { box-shadow: inset -3px 0 0 var(--fv-danger); }
    .fv-report .fv-item-name { font-weight: 700; color: var(--fv-ink); }
    .fv-report .fv-note {
        margin-top: .28rem;
        color: #3f4254;
        font-size: .76rem;
        line-height: 1.45;
    }
    .fv-report .fv-ok {
        display: flex;
        align-items: center;
        gap: .45rem;
        padding: .55rem .7rem;
        border: 1px dashed #d4edda;
        border-radius: .6rem;
        background: #f6fffa;
        color: #0f8a46;
        font-size: .8rem;
        font-weight: 700;
    }
    .fv-report .fv-callout {
        border: 1px solid var(--fv-line);
        border-radius: .6rem;
        background: var(--fv-soft);
        padding: .55rem .75rem;
        font-size: .8rem;
        line-height: 1.5;
        color: #3f4254;
        margin-bottom: .85rem;
    }
    .fv-report .fv-fold {
        border: 1px solid var(--fv-line);
        border-radius: .6rem;
        margin-top: .55rem;
        overflow: hidden;
    }
    .fv-report .fv-fold summary {
        cursor: pointer;
        list-style: none;
        padding: .45rem .7rem;
        font-size: .78rem;
        font-weight: 800;
        background: var(--fv-soft);
    }
    .fv-report .fv-fold summary::-webkit-details-marker { display: none; }
    .fv-report .fv-fold ul {
        margin: 0;
        padding: .35rem .7rem .5rem;
        columns: 2;
        column-gap: 1.25rem;
    }
    .fv-report .fv-fold li {
        break-inside: avoid;
        padding: .18rem 0;
        font-size: .76rem;
        color: #3f4254;
        list-style: disc inside;
    }
    .fv-report .badge-soft-danger { background: #fff5f8; color: #f1416c; }
    .fv-report .badge-soft-warning { background: #fff8dd; color: #c59a00; }
    @media (max-width: 991.98px) {
        .fv-report .fv-meta,
        .fv-report .fv-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .fv-report .fv-stat:nth-child(2) { border-inline-end: 0; }
        .fv-report .fv-fold ul { columns: 1; }
    }
    @media print {
        .fv-actions, .app-sidebar, .app-header, .btn { display: none !important; }
        .fv-report .fv-doc { box-shadow: none; border-color: #ddd; }
    }
</style>
@endsection

@section('content')
<div class="container-fluid pt-1 pb-3 fv-report" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    @if (session('success')) <div class="alert alert-success py-2 mb-3">{{ session('success') }}</div> @endif
    @if (session('error')) <div class="alert alert-danger py-2 mb-3">{{ session('error') }}</div> @endif

    <div class="fv-doc">
        <div class="fv-head">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div class="min-w-0">
                    <div class="fv-kicker">
                        <span>{{ $reportTitle }}</span>
                        <span class="ref">{{ $visit->reference_no }}</span>
                        <span class="{{ $statusBadge[$visit->status] ?? 'fv-st' }}">{{ __('franchise::lang.visit_status_'.$visit->status) }}</span>
                    </div>
                    <h1>{{ $branchName }}</h1>
                    <p class="fv-sub">{{ $companyName }}</p>
                </div>
                <div class="fv-actions d-flex flex-wrap gap-1">
                    <a href="{{ route($vr['index']) }}" class="btn btn-sm btn-light">{{ __('franchise::lang.visit_back_list') }}</a>
                    <button type="button" class="btn btn-sm btn-light" onclick="window.print()">{{ __('franchise::lang.visit_print_report') }}</button>
                    @if (! empty($canApprove))
                        <form method="post" action="{{ route($vr['approve'], $visit->id) }}">
                            @csrf
                            <button class="btn btn-sm btn-primary">{{ __('franchise::lang.visit_approve_report') }}</button>
                        </form>
                    @endif
                </div>
            </div>

            <dl class="fv-meta">
                <div>
                    <dt>{{ __('franchise::lang.visit_company') }}</dt>
                    <dd title="{{ $companyName }}">{{ $companyName }}</dd>
                </div>
                <div>
                    <dt>{{ __('franchise::lang.visit_date') }}</dt>
                    <dd>{{ $visitedAt }}</dd>
                </div>
                <div>
                    <dt>{{ __('franchise::lang.visit_supervisor') }}</dt>
                    <dd title="{{ $supervisorName }}">{{ $supervisorName }}</dd>
                </div>
                <div>
                    <dt>{{ __('franchise::lang.visit_match_rate') }}</dt>
                    <dd>{{ $matchRate }}%</dd>
                </div>
            </dl>
        </div>

        <div class="fv-strip">
            <div class="fv-stat is-ok">
                <div class="n">{{ $passCount }}</div>
                <div class="l">{{ __('franchise::lang.visit_result_pass') }}</div>
            </div>
            <div class="fv-stat is-follow">
                <div class="n">{{ $followCount }}</div>
                <div class="l">{{ __('franchise::lang.visit_result_follow_up') }}</div>
            </div>
            <div class="fv-stat is-unverified">
                <div class="n">{{ $unverifiedCount }}</div>
                <div class="l">{{ __('franchise::lang.visit_result_unverified') }}</div>
            </div>
            <div class="fv-stat is-follow">
                <div class="n">{{ $criticalCount }}</div>
                <div class="l">{{ __('franchise::lang.visit_critical_open') }}</div>
            </div>
            <div class="fv-stat">
                <div class="n">{{ $issues->count() }}</div>
                <div class="l">{{ __('franchise::lang.visit_issues_count') }}</div>
            </div>
        </div>

        <div class="fv-body">
            <h2 class="fv-sec">{{ __('franchise::lang.visit_issues') }}</h2>
            @if ($isFranchisee)
                <p class="fv-hint">{{ __('franchise::lang.visit_report_intro') }}</p>
            @endif

            @if ($issues->isEmpty())
                <div class="fv-ok">
                    <i class="ki-outline ki-check-circle fs-3"></i>
                    {{ __('franchise::lang.visit_ok_state') }}
                </div>
            @else
                <div class="table-responsive">
                    <table class="fv-table">
                        <thead>
                            <tr>
                                <th>{{ __('franchise::lang.visit_section') }}</th>
                                <th>{{ __('franchise::lang.visit_item') }}</th>
                                <th>{{ __('franchise::lang.status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($issuesByList as $listId => $rows)
                                @foreach ($rows as $row)
                                    @php
                                        $kind = $row->result === 'unverified' ? 'unverified' : 'follow';
                                    @endphp
                                    <tr class="is-{{ $kind }} {{ $row->is_critical ? 'is-crit' : '' }}">
                                        <td class="text-muted fw-bold" style="width:18%">{{ $listTitles[$row->list_id] ?? $row->list_id }}</td>
                                        <td>
                                            <div class="fv-item-name">{{ $useAr ? $row->label_ar : $row->label_en }}</div>
                                            @if ($row->notes)
                                                <div class="fv-note">{{ $row->notes }}</div>
                                            @endif
                                        </td>
                                        <td style="width:22%" class="text-nowrap">
                                            @if ($row->is_critical)
                                                <span class="badge badge-soft-danger">{{ __('franchise::lang.visit_critical') }}</span>
                                            @endif
                                            <span class="badge {{ $kind === 'unverified' ? 'badge-soft-warning' : 'badge-soft-danger' }}">
                                                {{ __('franchise::lang.visit_result_'.$row->result) }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($visit->supervisor_notes)
                <h2 class="fv-sec mt-4 mb-2">{{ __('franchise::lang.visit_supervisor_notes') }}</h2>
                <div class="fv-callout">{{ $visit->supervisor_notes }}</div>
            @endif

            @if ($passed->isNotEmpty())
                <details class="fv-fold">
                    <summary>{{ __('franchise::lang.visit_passed_section') }} · {{ $passed->count() }}</summary>
                    <ul>
                        @foreach ($passed as $row)
                            <li>{{ $useAr ? $row->label_ar : $row->label_en }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif

            @if ($notApplicable->isNotEmpty())
                <details class="fv-fold">
                    <summary>{{ __('franchise::lang.visit_na_section') }} · {{ $notApplicable->count() }}</summary>
                    <ul>
                        @foreach ($notApplicable as $row)
                            <li>{{ $useAr ? $row->label_ar : $row->label_en }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    </div>
</div>
@endsection
