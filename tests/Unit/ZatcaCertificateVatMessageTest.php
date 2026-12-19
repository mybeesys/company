<?php

namespace Tests\Unit;

use Modules\Zatca\Services\ZatcaResponseFormatter;
use Tests\TestCase;

class ZatcaCertificateVatMessageTest extends TestCase
{
    public function test_old_stored_certificate_vat_message_is_rewritten(): void
    {
        app()->setLocale('ar');

        $formatter = app(ZatcaResponseFormatter::class);
        $old = 'الرقم الضريبي في الإعدادات لا يطابق الرقم الموجود في شهادة المصادقة. استخدم نفس الـ VAT المسجّل في الشهادة.';

        $this->assertTrue($formatter->isCertificateVatMismatch($old));
        $this->assertSame(
            __('zatca::lang.zatca_err_certificate_permissions'),
            $formatter->presentStored($old)
        );
        $this->assertStringNotContainsString('VAT', $formatter->presentStored($old));
    }

    public function test_zatca_english_certificate_vat_rejection_is_detected(): void
    {
        $formatter = app(ZatcaResponseFormatter::class);
        $raw = 'The VAT registration number of the seller must match the VAT number that exists in the authentication certificate.';

        $this->assertTrue($formatter->isCertificateVatMismatch($raw));
        $this->assertFalse($formatter->isCertificateVatMismatch('Invalid buyer VAT number'));
    }
}
