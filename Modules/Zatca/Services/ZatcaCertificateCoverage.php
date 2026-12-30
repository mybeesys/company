<?php

namespace Modules\Zatca\Services;

use Modules\Zatca\Models\ZatcaSetting;

/**
 * Reads the invoice types written into the production CSID.
 * ZATCA stores that value in the certificate SAN as title=0100|1000|1100.
 */
class ZatcaCertificateCoverage
{
    public const SIMPLIFIED = '0100';

    public const STANDARD = '1000';

    public const BOTH = '1100';

    public function certificateInvoiceType(ZatcaSetting $setting): ?string
    {
        $credentials = $setting->generated_credentials ?? [];
        $certificate = is_array($credentials) ? (string) ($credentials['cert_production'] ?? '') : '';

        return $this->invoiceTypeFromCertificate($certificate);
    }

    public function effectiveInvoiceType(ZatcaSetting $setting): ?string
    {
        $fromCertificate = $this->certificateInvoiceType($setting);
        if ($fromCertificate !== null) {
            return $fromCertificate;
        }

        $fromSetting = (string) ($setting->invoice_type ?? '');

        return in_array($fromSetting, [self::SIMPLIFIED, self::STANDARD, self::BOTH], true)
            ? $fromSetting
            : null;
    }

    public function unsupportedReportMessage(ZatcaSetting $setting, string $reportType): ?string
    {
        $coverage = $this->effectiveInvoiceType($setting);
        $reportType = strtoupper($reportType);

        if ($reportType === 'B2B' && $coverage === self::SIMPLIFIED) {
            return __('zatca::lang.zatca_err_csid_no_standard');
        }

        if ($reportType === 'B2C' && $coverage === self::STANDARD) {
            return __('zatca::lang.zatca_err_csid_no_simplified');
        }

        return null;
    }

    public function coverageWarning(ZatcaSetting $setting): ?string
    {
        $coverage = $this->certificateInvoiceType($setting);
        if ($coverage === self::SIMPLIFIED) {
            return __('zatca::lang.zatca_warn_csid_simplified_only');
        }
        if ($coverage === self::STANDARD) {
            return __('zatca::lang.zatca_warn_csid_standard_only');
        }

        return null;
    }

    public function invoiceTypeFromCertificate(string $certificate): ?string
    {
        $pem = $this->toPem($certificate);
        if ($pem === null) {
            return null;
        }

        $parsed = @openssl_x509_parse($pem);
        if (! is_array($parsed)) {
            return null;
        }

        $san = (string) ($parsed['extensions']['subjectAltName'] ?? '');

        return $this->invoiceTypeFromSan($san);
    }

    public function invoiceTypeFromSan(string $san): ?string
    {
        if (preg_match('/(?:^|[,\\s])title\\s*=\\s*(0100|1000|1100)\\b/', $san, $match)) {
            return $match[1];
        }

        return null;
    }

    private function toPem(string $certificate): ?string
    {
        $certificate = trim($certificate);
        if ($certificate === '') {
            return null;
        }

        if (str_contains($certificate, 'BEGIN CERTIFICATE')) {
            return $certificate;
        }

        $decoded = base64_decode($certificate, true);
        if (is_string($decoded) && $decoded !== '') {
            if (str_contains($decoded, 'BEGIN CERTIFICATE')) {
                return $decoded;
            }
            $certificate = $decoded;
        }

        $body = preg_replace('/\s+/', '', $certificate) ?? '';
        if ($body === '' || ! preg_match('/^[A-Za-z0-9+\/=]+$/', $body)) {
            return null;
        }

        return "-----BEGIN CERTIFICATE-----\n".chunk_split($body, 64, "\n")."-----END CERTIFICATE-----\n";
    }
}
