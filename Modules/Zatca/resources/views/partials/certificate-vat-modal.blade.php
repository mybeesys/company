@php
    $canOpenSettings = auth()->user()?->hasDashboardPermission(\Modules\Zatca\Support\ZatcaPermissions::SETTINGS_SHOW);
    $autoOpenCertificateVatModal = (bool) ($autoOpenCertificateVatModal ?? false);
@endphp
<div class="modal fade" id="zatca-cert-vat-modal" tabindex="-1" aria-labelledby="zatca-cert-vat-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content z-cert-vat-modal">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title fs-4 fw-bold" id="zatca-cert-vat-modal-title">
                    {{ __('zatca::lang.zatca_err_certificate_permissions_title') }}
                </h2>
                <button type="button" class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal" aria-label="{{ __('zatca::lang.zatca_err_certificate_permissions_close') }}">
                    <i class="ki-outline ki-cross fs-1"></i>
                </button>
            </div>
            <div class="modal-body pt-4">
                <p class="z-cert-vat-modal__lead">{{ __('zatca::lang.zatca_err_certificate_permissions_lead') }}</p>
                <p>{{ __('zatca::lang.zatca_err_certificate_permissions_why') }}</p>
                <p class="mb-0">{{ __('zatca::lang.zatca_err_certificate_permissions_action') }}</p>
            </div>
            <div class="modal-footer border-0 pt-0">
                @if ($canOpenSettings)
                    <a href="{{ route('zatca.settings.edit', ['tab' => 'connection']) }}" class="btn btn-light-primary">
                        {{ __('zatca::lang.zatca_err_certificate_permissions_settings') }}
                    </a>
                @endif
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">
                    {{ __('zatca::lang.zatca_err_certificate_permissions_close') }}
                </button>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    const modalEl = document.getElementById('zatca-cert-vat-modal');
    if (!modalEl || typeof bootstrap === 'undefined') {
        return;
    }

    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-zatca-cert-vat-modal]');
        if (!trigger) {
            return;
        }
        event.preventDefault();
        modal.show();
    });

    @if ($autoOpenCertificateVatModal)
        modal.show();
    @endif
})();
</script>
