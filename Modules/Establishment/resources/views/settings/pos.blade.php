@extends('establishment::layouts.master')

@php
    $t = fn (string $key, array $replace = []) => __('establishment::pos-settings.'.$key, $replace);
    $locale = app()->getLocale();
    $crossesMidnight = ($settings['day_end_time'] ?? '00:00') <= ($settings['day_start_time'] ?? '00:00');
@endphp

@section('title', $t('page_title'))

@section('content')
    <div class="d-flex flex-column gap-5">
        <div>
            <h1 class="fs-2hx fw-bold mb-2">{{ $t('page_title') }}</h1>
            <p class="text-muted fs-6 mb-0 mw-800px">{{ $t('page_hint') }}</p>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0 ps-5">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (! $configured)
            <div class="alert alert-warning">{{ $t('default_notice') }}</div>
        @endif

        <form method="POST" action="{{ route('pos-settings.update') }}" class="form" id="pos_settings_form">
            @csrf
            @method('patch')
            <x-form.form-card :title="$t('window')" bodyClass="d-flex flex-column gap-5">
                <p class="text-muted fs-7 mb-0">{{ $t('window_hint') }}</p>
                <div class="row g-4">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ $t('day_start_time') }}</label>
                        <input type="time" name="day_start_time" class="form-control form-control-solid" value="{{ old('day_start_time', $settings['day_start_time']) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ $t('day_end_time') }}</label>
                        <input type="time" name="day_end_time" class="form-control form-control-solid" value="{{ old('day_end_time', $settings['day_end_time']) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ $t('timezone') }}</label>
                        <input type="text" class="form-control form-control-solid" value="{{ $settings['timezone'] }}" readonly>
                    </div>
                </div>
                <div class="text-muted fs-8">{{ $crossesMidnight ? $t('crosses_midnight') : $t('same_day_window') }}</div>
            </x-form.form-card>
            <div class="mt-5">
                <x-form.form-buttons cancelUrl="{{ url('/Register-Report') }}" id="pos_settings_form" />
            </div>
        </form>

        <x-form.form-card :title="$t('day_ops')" bodyClass="d-flex flex-column gap-5">
            <p class="text-muted fs-7 mb-0">{{ $t('day_ops_hint') }}</p>
            <form method="GET" action="{{ route('pos-settings.edit') }}" class="row g-4 align-items-end">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ $t('branch') }}</label>
                    <select name="establishment_id" class="form-select form-select-solid" onchange="this.form.submit()">
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((int) $selectedBranchId === (int) $branch->id)>
                                {{ $locale === 'ar' ? $branch->name : ($branch->name_en ?: $branch->name) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ $t('business_date') }}</label>
                    <input type="date" name="business_date" class="form-control form-control-solid" value="{{ $businessDate }}" onchange="this.form.submit()">
                </div>
            </form>

            @if ($snapshot)
                <div class="row g-4">
                    <div class="col-md-3">
                        <div class="border rounded p-4">
                            <div class="text-muted fs-8">{{ $t('hours') }}</div>
                            <div class="fs-2 fw-bold">{{ \Modules\Establishment\Services\PosBusinessDayService::formatHours((float) $snapshot['hours']) }}</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="border rounded p-4">
                            <div class="text-muted fs-8">{{ $t('shift_count') }}</div>
                            <div class="fs-2 fw-bold">{{ $snapshot['shift_count'] }}</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="border rounded p-4">
                            <div class="text-muted fs-8">{{ $t('open_shifts') }}</div>
                            <div class="fs-2 fw-bold">{{ $snapshot['open_shifts'] }}</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="border rounded p-4">
                            <div class="text-muted fs-8">{{ $t('closed_shifts') }}</div>
                            <div class="fs-2 fw-bold">{{ $snapshot['closed_shifts'] }}</div>
                        </div>
                    </div>
                </div>
                <div class="text-muted fs-7">
                    {{ $t('window_range') }}:
                    {{ $windowStart->format('Y-m-d H:i') }}
                    →
                    {{ $windowEnd->format('Y-m-d H:i') }}
                    ·
                    {{ $openDay ? $t('day_open') : $t('no_manual_day') }}
                </div>
                <a href="{{ url('/Register-Report') }}?business_date_from={{ $businessDate }}&business_date_to={{ $businessDate }}&establishment_id={{ $selectedBranchId }}" class="btn btn-light-primary align-self-start">
                    {{ $t('show_report') }}
                </a>
            @endif

            <div class="d-flex flex-wrap gap-3">
                @if (! $openDay)
                    <form method="POST" action="{{ route('pos-settings.days.open') }}">
                        @csrf
                        <input type="hidden" name="establishment_id" value="{{ $selectedBranchId }}">
                        <input type="hidden" name="business_date" value="{{ $businessDate }}">
                        <button type="submit" class="btn btn-primary" @disabled($selectedBranchId <= 0)>{{ $t('open_day') }}</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('pos-settings.days.close') }}">
                        @csrf
                        <input type="hidden" name="establishment_id" value="{{ $selectedBranchId }}">
                        <button type="submit" class="btn btn-danger">{{ $t('close_day') }}</button>
                    </form>
                @endif
            </div>
        </x-form.form-card>

        <x-form.form-card :title="$t('recent_days')" bodyClass="d-flex flex-column gap-4">
            @if ($recentDays->isEmpty())
                <div class="text-muted fs-7">{{ $t('no_recent_days') }}</div>
            @else
                <div class="table-responsive">
                    <table class="table table-row-bordered align-middle gs-0 gy-3 mb-0">
                        <thead>
                            <tr class="fw-bold text-muted">
                                <th>{{ $t('business_date') }}</th>
                                <th>{{ $t('branch') }}</th>
                                <th>{{ $t('opened_at') }}</th>
                                <th>{{ $t('closed_at') }}</th>
                                <th>{{ $t('hours') }}</th>
                                <th>{{ __('report::fields.status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentDays as $day)
                                @php
                                    $branch = $day->establishment;
                                    $hours = \Modules\Establishment\Services\PosBusinessDayService::hoursBetween($day->opened_at, $day->closed_at);
                                @endphp
                                <tr>
                                    <td>{{ $day->business_date?->format('Y-m-d') }}</td>
                                    <td>{{ $branch ? ($locale === 'ar' ? $branch->name : ($branch->name_en ?: $branch->name)) : '—' }}</td>
                                    <td>{{ $day->opened_at?->timezone($settings['timezone'])->format('Y-m-d H:i') }}</td>
                                    <td>{{ $day->closed_at?->timezone($settings['timezone'])->format('Y-m-d H:i') ?: '—' }}</td>
                                    <td>{{ \Modules\Establishment\Services\PosBusinessDayService::formatHours($hours) }}</td>
                                    <td>{{ $day->status === 'open' ? $t('status_open') : $t('status_closed') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-form.form-card>
    </div>
@endsection
