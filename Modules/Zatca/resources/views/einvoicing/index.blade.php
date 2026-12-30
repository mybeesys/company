@extends('layouts.app')

@section('title', __('zatca::lang.einvoicing_page_title'))

@section('css')
@include('zatca::partials.ui-styles')
@endsection

@php
    $autoOpenCertificateVatModal = false;
    $certificateVatFormatter = app(\Modules\Zatca\Services\ZatcaResponseFormatter::class);
    foreach ((session('sync_feedback')['items'] ?? []) as $feedbackItem) {
        if (! empty($feedbackItem['ok'])) {
            continue;
        }
        foreach (($feedbackItem['errors'] ?? []) as $feedbackError) {
            if ($certificateVatFormatter->isCertificateVatMismatch($feedbackError['message'] ?? '')) {
                $autoOpenCertificateVatModal = true;
                break 2;
            }
        }
        if ($certificateVatFormatter->isCertificateVatMismatch($feedbackItem['summary'] ?? '')) {
            $autoOpenCertificateVatModal = true;
            break;
        }
    }
@endphp

@section('content')
@php
    $activeTab = $activeTab ?? 'send';
    $listingRoute = $zatcaListingRoute ?? 'zatca.einvoicing.index';
@endphp

<div class="container-fluid zatca-settings py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="fs-2 fw-bold mb-1">{{ __('zatca::lang.einvoicing_page_title') }}</h1>
            <p class="text-muted mb-0">{{ __('zatca::lang.einvoicing_page_subtitle') }}</p>
        </div>
        @if (auth()->user()?->hasDashboardPermission(\Modules\Zatca\Support\ZatcaPermissions::SETTINGS_SHOW)
            || auth()->user()?->hasDashboardPermission(\Modules\Zatca\Support\ZatcaPermissions::OPERATIONS_SHOW))
            <a href="{{ route('zatca.settings.edit', ['tab' => 'connection']) }}" class="btn btn-light-primary btn-sm">
                <i class="fa fa-cog me-1"></i>
                {{ __('zatca::lang.menu_card') }}
            </a>
        @endif
    </div>

    @include('zatca::partials.sync-feedback')

    @php
        $certificateCoverageWarning = isset($setting)
            ? app(\Modules\Zatca\Services\ZatcaCertificateCoverage::class)->coverageWarning($setting)
            : null;
    @endphp
    @if ($certificateCoverageWarning)
        <div class="alert alert-warning">{{ $certificateCoverageWarning }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="d-flex flex-column flex-row-fluid gap-5">
        <ul class="nav nav-tabs nav-line-tabs nav-stretch fs-4 border-0 fw-bold" role="tablist">
            <li class="nav-item" role="presentation">
                <a class="nav-link justify-content-center text-active-gray-800 {{ $activeTab === 'send' ? 'active' : '' }}"
                   href="{{ route($listingRoute, array_filter(['tab' => 'send', 'zatca_status' => request('zatca_status')])) }}">
                    {{ __('zatca::lang.tab_send_sell') }}
                </a>
            </li>
            <li class="nav-item" role="presentation">
                <a class="nav-link justify-content-center text-active-gray-800 {{ $activeTab === 'returns' ? 'active' : '' }}"
                   href="{{ route($listingRoute, array_filter(['tab' => 'returns', 'zatca_return_status' => request('zatca_return_status')])) }}">
                    {{ __('zatca::lang.tab_send_returns') }}
                </a>
            </li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade {{ $activeTab === 'send' ? 'show active' : '' }}"
                 id="zatca_send_sell_tab"
                 role="tabpanel">
                @include('zatca::settings.partials.send-sell-invoice')
            </div>

            <div class="tab-pane fade {{ $activeTab === 'returns' ? 'show active' : '' }}"
                 id="zatca_send_returns_tab"
                 role="tabpanel">
                @include('zatca::settings.partials.send-sell-returns')
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
@include('zatca::partials.certificate-vat-modal', ['autoOpenCertificateVatModal' => $autoOpenCertificateVatModal ?? false])
<script>
(function () {
    const select2Options = {
        width: '100%',
        dir: document.documentElement.getAttribute('dir') || 'ltr',
    };

    function initSelect2(scope) {
        $(scope).find('select.select-2').each(function () {
            const $el = $(this);
            if ($el.hasClass('select2-hidden-accessible')) {
                $el.select2('destroy');
            }
            $el.select2(select2Options);
        });
    }

    if ($('#zatca_send_sell_tab').hasClass('active')) {
        initSelect2('#zatca_send_sell_tab');
    }
    if ($('#zatca_send_returns_tab').hasClass('active')) {
        initSelect2('#zatca_send_returns_tab');
    }
})();
</script>
@include('zatca::settings.partials.send-scripts')
@endsection
