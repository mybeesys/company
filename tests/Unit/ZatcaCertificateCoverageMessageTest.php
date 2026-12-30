<?php

namespace Tests\Unit;

use Modules\Zatca\Models\ZatcaSetting;
use Modules\Zatca\Services\ZatcaCertificateCoverage;
use Modules\Zatca\Services\ZatcaResponseFormatter;
use RuntimeException;
use Tests\TestCase;

class ZatcaCertificateCoverageMessageTest extends TestCase
{
    public function test_standard_document_rejection_is_not_shown_as_vat_mismatch(): void
    {
        app()->setLocale('ar');

        $formatter = app(ZatcaResponseFormatter::class);
        $payload = [
            'validationResults' => [
                'errorMessages' => [[
                    'type' => 'ERROR',
                    'code' => 'certificate-permissions',
                    'category' => 'CERTIFICATE_ERRORS',
                    'message' => 'Production CSID does not cover Standard documents',
                    'status' => 'ERROR',
                ]],
                'status' => 'ERROR',
            ],
            'clearanceStatus' => 'NOT_CLEARED',
        ];

        $formatted = $formatter->fromThrowable(new RuntimeException(json_encode($payload, JSON_UNESCAPED_UNICODE)));
        $plain = $formatter->toPlainText($formatted);

        $this->assertSame(__('zatca::lang.zatca_err_csid_no_standard'), $plain);
        $this->assertFalse($formatter->isCertificateVatMismatch($plain));
        $this->assertStringNotContainsString('الرقم الضريبي', $plain);
    }

    public function test_stored_wrong_vat_text_is_corrected_from_raw_payload(): void
    {
        app()->setLocale('ar');

        $formatter = app(ZatcaResponseFormatter::class);
        $raw = json_encode([
            'validationResults' => [
                'errorMessages' => [[
                    'code' => 'certificate-permissions',
                    'message' => 'Production CSID does not cover Standard documents',
                ]],
            ],
            'clearanceStatus' => 'NOT_CLEARED',
        ], JSON_UNESCAPED_UNICODE);

        $shown = $formatter->presentSyncError(
            'الرقم الضريبي في إعدادات الربط لا يطابق الرقم المسجّل في شهادة الربط الحالية.',
            ['raw_message' => $raw]
        );

        $this->assertSame(__('zatca::lang.zatca_err_csid_no_standard'), $shown);
        $this->assertFalse($formatter->isCertificateVatMismatch($shown));
    }

    public function test_real_vat_certificate_rejection_still_maps_to_vat_message(): void
    {
        app()->setLocale('ar');

        $formatter = app(ZatcaResponseFormatter::class);
        $formatted = $formatter->fromPayload([
            'validationResults' => [
                'errorMessages' => [[
                    'code' => 'certificate-permissions',
                    'message' => 'The VAT registration number of the seller must match the VAT number that exists in the authentication certificate.',
                ]],
            ],
        ]);

        $this->assertSame(
            __('zatca::lang.zatca_err_certificate_permissions'),
            $formatted['errors'][0]['message']
        );
        $this->assertTrue($formatter->isCertificateVatMismatch($formatted['errors'][0]['message']));
    }

    public function test_simplified_certificate_blocks_standard_invoices(): void
    {
        app()->setLocale('ar');

        $coverage = app(ZatcaCertificateCoverage::class);
        $setting = new ZatcaSetting(['invoice_type' => '0100']);

        $this->assertSame('0100', $coverage->invoiceTypeFromSan('DirName: UID = 302032482800003, title = 0100, registeredAddress = 8137'));
        $this->assertSame(
            __('zatca::lang.zatca_err_csid_no_standard'),
            $coverage->unsupportedReportMessage($setting, 'B2B')
        );
        $this->assertNull($coverage->unsupportedReportMessage($setting, 'B2C'));
    }

    public function test_both_invoice_types_are_the_default_option(): void
    {
        $this->assertSame('1100', \Modules\Zatca\Models\ZatcaSetting::DEFAULT_INVOICE_TYPE);

        $controller = (string) file_get_contents(dirname(__DIR__, 2).'/Modules/Zatca/Http/Controllers/ZatcaSettingController.php');
        $this->assertMatchesRegularExpression(
            "/'invoiceTypes'\\s*=>\\s*\\[\\s*ZatcaSetting::DEFAULT_INVOICE_TYPE\\s*=>/",
            $controller
        );

        $merged = app(\Modules\Zatca\Services\ZatcaCompanyDefaultsService::class)
            ->mergeForForm(new \Modules\Zatca\Models\ZatcaSetting(['invoice_type' => '']), []);

        $this->assertSame('1100', $merged['values']['invoice_type']);
    }

    public function test_local_coverage_denial_keeps_its_own_message(): void
    {
        app()->setLocale('ar');

        $formatter = app(ZatcaResponseFormatter::class);
        $message = __('zatca::lang.zatca_err_csid_no_standard');
        $formatted = $formatter->fromThrowable(new RuntimeException($message));

        $this->assertSame($message, $formatted['summary']);
    }
}
