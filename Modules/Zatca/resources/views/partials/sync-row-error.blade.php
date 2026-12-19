@php
    $formatter = app(\Modules\Zatca\Services\ZatcaResponseFormatter::class);
    $rawError = (string) ($error ?? '');
    $errorText = $formatter->presentStored($rawError);
    $errorLines = preg_split("/\r\n|\n|\r/", $errorText) ?: [];
    $firstError = $errorLines[0] ?? $errorText;
    $isCertificateMismatch = $formatter->isCertificateVatMismatch($rawError)
        || $formatter->isCertificateVatMismatch($errorText);
    $limit = (int) ($limit ?? 120);
@endphp
@if ($isCertificateMismatch)
    <button type="button"
            class="z-sync-row-error z-sync-row-error--action mt-1"
            data-zatca-cert-vat-modal
            title="{{ __('zatca::lang.zatca_err_certificate_permissions_details') }}">
        <span>{{ \Illuminate\Support\Str::limit($firstError, $limit) }}</span>
        <span class="z-sync-row-error__more">{{ __('zatca::lang.zatca_err_certificate_permissions_details') }}</span>
    </button>
@else
    <div class="z-sync-row-error mt-1" title="{{ $errorText }}">
        {{ \Illuminate\Support\Str::limit($firstError, $limit) }}
        @if (count($errorLines) > 1)
            <div class="text-muted">+{{ count($errorLines) - 1 }}</div>
        @endif
    </div>
@endif
