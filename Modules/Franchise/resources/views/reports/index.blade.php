@extends('layouts.app')
@section('title', __('franchise::lang.reports_title'))

@section('css')
    <style>
        @media print {
            .no-print { display: none !important; }
        }
    </style>
@stop

@section('content')
    <section class="content-header py-3">
        <h2 class="mb-2">@lang('franchise::lang.reports_title')</h2>
        <p class="text-muted mb-4">@lang('franchise::lang.reports_title_hint')</p>

        <section class="d-flex flex-wrap">
            @foreach ($reports as $item)
                <a href="{{ $item['url'] }}"
                    class="border border-gray-300 border-dashed rounded min-w-250px flex-grow-1 flex-shrink-0 p-5 m-3 d-block text-decoration-none hover-elevate-up"
                    style="flex-basis: calc(25% - 24px); max-width: calc(25% - 24px);"
                    onclick="trackFranchiseReportView('{{ $item['name'] }}')">
                    <div class="d-flex flex-column align-items-center text-center">
                        <div class="mb-3">
                            <i class="{{ $item['icon'] }} fs-2x text-primary"></i>
                        </div>
                        <div class="fw-semibold fs-6 text-gray-800 text-wrap">
                            @lang($item['translation'])
                        </div>
                        @if ($item['last_used_at'])
                            <div class="text-muted fs-8 mt-2">
                                @lang('franchise::lang.report_last_used'): {{ \Carbon\Carbon::parse($item['last_used_at'])->diffForHumans() }}
                            </div>
                        @else
                            <div class="text-muted fs-8 mt-5"></div>
                        @endif
                    </div>
                </a>
            @endforeach
        </section>
    </section>
@endsection

@section('script')
    <script>
        function trackFranchiseReportView(reportName) {
            fetch('{{ route('franchise.reports.track') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ name: reportName })
            });
        }
    </script>
@stop
