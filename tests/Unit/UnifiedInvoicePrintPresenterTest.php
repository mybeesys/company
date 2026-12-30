<?php

namespace Tests\Unit;

use Illuminate\Support\Collection;
use Modules\ClientsAndSuppliers\Models\Contact;
use Modules\General\Models\Transaction;
use Modules\General\Models\TransactionSellLine;
use Modules\General\Support\UnifiedInvoicePrintPresenter;
use Tests\TestCase;

class UnifiedInvoicePrintPresenterTest extends TestCase
{
    private function company(): object
    {
        return (object) [
            'name' => 'MyBee Co',
            'name_ar' => 'شركتي',
            'tax_name' => 'شركة الاختبار التجارية',
            'tax_number' => '300000000000003',
            'commercial_register' => '1010101010',
            'street_name' => 'King Fahd',
            'city' => 'Riyadh',
            'state' => 'Riyadh',
            'postal_code' => '12345',
            'mobile' => '0500000000',
        ];
    }

    private function contact(string $name = 'Supplier X'): Contact
    {
        $contact = new Contact;
        $contact->forceFill([
            'name' => $name,
            'tax_number' => '310000000000003',
            'commercial_register' => '2020202020',
            'mobile_number' => '0555555555',
        ]);
        $contact->setRelation('billingAddress', null);

        return $contact;
    }

    private function transaction(string $type, Contact $contact): Transaction
    {
        $tx = new Transaction;
        $tx->forceFill([
            'type' => $type,
            'ref_no' => 'T-001',
            'transaction_date' => '2026-08-01',
            'due_date' => null,
            'payment_status' => 'due',
            'total_before_tax' => 100,
            'tax_amount' => 15,
            'final_total' => 115,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'parent_id' => null,
        ]);
        $tx->setRelation('client', $contact);
        $tx->setRelation('sell_lines', new Collection);
        $tx->setRelation('purchases_lines', new Collection);
        $tx->setRelation('payment', new Collection);
        $tx->setRelation('parentSell', null);
        $tx->setRelation('zatcaInvoiceSync', null);

        return $tx;
    }

    public function test_supports_only_invoice_family_types(): void
    {
        $this->assertTrue(UnifiedInvoicePrintPresenter::supports('sell'));
        $this->assertTrue(UnifiedInvoicePrintPresenter::supports('purchases'));
        $this->assertTrue(UnifiedInvoicePrintPresenter::supports('sell-return'));
        $this->assertTrue(UnifiedInvoicePrintPresenter::supports('purchases-return'));
        $this->assertTrue(UnifiedInvoicePrintPresenter::supports('quotation'));
        $this->assertFalse(UnifiedInvoicePrintPresenter::supports('purchases-order'));
    }

    public function test_sales_invoice_company_is_seller_client_is_buyer(): void
    {
        $data = UnifiedInvoicePrintPresenter::build(
            $this->transaction('sell', $this->contact('Customer A')),
            $this->company(),
            '<svg></svg>',
            true
        );

        $this->assertSame('البائع', $data['sellerRoleAr']);
        $this->assertSame('العميل', $data['buyerRoleAr']);
        $this->assertSame('شركة الاختبار التجارية', $data['seller']['name']);
        $this->assertSame('Customer A', $data['buyer']['name']);
        $this->assertFalse($data['isPurchaseSide']);
        $this->assertNotEmpty($data['seller']['address_lines']);
        $this->assertArrayHasKey('localeAr', $data);
    }

    public function test_purchase_invoice_supplier_is_seller_company_is_buyer(): void
    {
        $data = UnifiedInvoicePrintPresenter::build(
            $this->transaction('purchases', $this->contact('Vendor B')),
            $this->company(),
            '<svg></svg>',
            true
        );

        $this->assertSame('المورد', $data['sellerRoleAr']);
        $this->assertSame('المشتري', $data['buyerRoleAr']);
        $this->assertSame('Vendor B', $data['seller']['name']);
        $this->assertSame('شركة الاختبار التجارية', $data['buyer']['name']);
        $this->assertTrue($data['isPurchaseSide']);
    }

    public function test_purchase_return_keeps_supplier_as_seller(): void
    {
        $data = UnifiedInvoicePrintPresenter::build(
            $this->transaction('purchases-return', $this->contact('Vendor C')),
            $this->company(),
            '<svg></svg>',
            true
        );

        $this->assertSame('Vendor C', $data['seller']['name']);
        $this->assertTrue($data['isReturn']);
        $this->assertTrue($data['isPurchaseSide']);
    }

    public function test_quotation_uses_sales_layout_without_qr_or_due_date(): void
    {
        $quotation = $this->transaction('quotation', $this->contact('Customer Q'));
        $quotation->forceFill([
            'due_date' => '2026-08-20',
            'po_status' => 'pending',
            'status' => 'draft',
            'notice' => 'عرض لمدة أسبوع',
            'description' => 'الأسعار غير شاملة التركيب',
        ]);

        $data = UnifiedInvoicePrintPresenter::build(
            $quotation,
            $this->company(),
            '<svg></svg>',
            true
        );

        $this->assertTrue($data['isQuotation']);
        $this->assertFalse($data['showQr']);
        $this->assertFalse($data['showDueDate']);
        $this->assertFalse($data['showPaidDue']);
        $this->assertFalse($data['showPaymentStatus']);
        $this->assertFalse($data['showDocBadge']);
        $this->assertFalse($data['showTotalsHeading']);
        $this->assertSame('', $data['qrCode']);
        $this->assertSame('', $data['dueDate']);
        $this->assertSame('عرض سعر', $data['docTitleAr']);
        $this->assertSame('Quotation', $data['docTitleEn']);
        $this->assertSame('رقم عرض السعر', $data['numberLabelAr']);
        $this->assertNotSame('', $data['riyalSymbolSvg']);
        $this->assertStringContainsString('<svg', $data['riyalSymbolSvg']);
        $this->assertStringNotContainsString('SAR', $data['riyalSymbolSvg']);
        $this->assertSame('البائع', $data['sellerRoleAr']);
        $this->assertSame('العميل', $data['buyerRoleAr']);
        $this->assertSame('شركة الاختبار التجارية', $data['seller']['name']);
        $this->assertNotEmpty($data['documentNotes']);
        $this->assertArrayNotHasKey('disclaimerAr', $data);
    }

    public function test_sales_invoice_keeps_qr_due_date_and_payment_rows(): void
    {
        $data = UnifiedInvoicePrintPresenter::build(
            $this->transaction('sell', $this->contact('Customer A')),
            $this->company(),
            '<svg></svg>',
            true
        );

        $this->assertFalse($data['isQuotation']);
        $this->assertTrue($data['showQr']);
        $this->assertTrue($data['showDueDate']);
        $this->assertTrue($data['showPaidDue']);
        $this->assertTrue($data['showPaymentStatus']);
        $this->assertTrue($data['showDocBadge']);
        $this->assertTrue($data['showTotalsHeading']);
        $this->assertSame('<svg></svg>', $data['qrCode']);
        $this->assertSame('رقم الفاتورة', $data['numberLabelAr']);
        $this->assertSame('حالة الدفع', $data['statusLabelAr']);
        $this->assertSame([], $data['documentNotes']);
        $this->assertArrayNotHasKey('disclaimerAr', $data);
    }

    public function test_print_totals_expose_amount_before_discount(): void
    {
        $quotation = $this->transaction('quotation', $this->contact('Customer Q'));
        $quotation->forceFill([
            'total_before_tax' => 2800,
            'tax_amount' => 420,
            'final_total' => 3220,
            'discount_amount' => 0,
        ]);
        $quotation->setRelation('sell_lines', new Collection([
            $this->sellLine(3200, 400, 2800, 420, 3220),
        ]));

        $data = UnifiedInvoicePrintPresenter::build(
            $quotation,
            $this->company(),
            '',
            true
        );

        $this->assertSame(3200.0, $data['amountBeforeDiscount']);
        $this->assertSame(400.0, $data['totalLineDiscount']);
        $this->assertSame(400.0, $data['totalDiscount']);
        $this->assertSame(2800.0, $data['subtotalExVat']);
        $this->assertSame(420.0, $data['vatTotal']);
        $this->assertSame(3220.0, $data['grandTotal']);
        $this->assertSame('شركة الاختبار التجارية', $data['seller']['name']);
    }

    public function test_invoice_discount_is_removed_from_taxable_subtotal(): void
    {
        $invoice = $this->transaction('sell', $this->contact('Customer A'));
        $invoice->forceFill([
            'total_before_tax' => 11,
            'discount_amount' => 5,
            'discount_type' => 'fixed',
            'tax_amount' => 0.9,
            'final_total' => 6.9,
        ]);
        $invoice->setRelation('sell_lines', new Collection([
            $this->sellLine(11, 0, 11, 1.65, 12.65),
        ]));

        $data = UnifiedInvoicePrintPresenter::build(
            $invoice,
            $this->company(),
            '',
            true
        );

        $this->assertSame(11.0, $data['amountBeforeDiscount']);
        $this->assertSame(0.0, $data['totalLineDiscount']);
        $this->assertSame(5.0, $data['invoiceDiscount']);
        $this->assertSame(6.0, $data['subtotalExVat']);
        $this->assertSame(0.9, $data['vatTotal']);
        $this->assertSame(6.9, $data['grandTotal']);
    }

    public function test_line_and_invoice_discounts_are_listed_before_taxable_subtotal(): void
    {
        $invoice = $this->transaction('sell', $this->contact('Customer A'));
        $invoice->forceFill([
            'total_before_tax' => 100,
            'discount_amount' => 10,
            'discount_type' => 'fixed',
            'tax_amount' => 13.5,
            'final_total' => 103.5,
        ]);
        $invoice->setRelation('sell_lines', new Collection([
            $this->sellLine(110, 10, 100, 15, 115),
        ]));

        $data = UnifiedInvoicePrintPresenter::build(
            $invoice,
            $this->company(),
            '',
            true
        );

        $this->assertSame(110.0, $data['amountBeforeDiscount']);
        $this->assertSame(10.0, $data['totalLineDiscount']);
        $this->assertSame(10.0, $data['invoiceDiscount']);
        $this->assertSame(20.0, $data['totalDiscount']);
        $this->assertSame(90.0, $data['subtotalExVat']);
    }

    public function test_seller_name_falls_back_to_company_name_when_vat_name_is_empty(): void
    {
        $company = $this->company();
        $company->tax_name = '';

        $data = UnifiedInvoicePrintPresenter::build(
            $this->transaction('sell', $this->contact('Customer A')),
            $company,
            '',
            true
        );

        $this->assertSame('شركتي', $data['seller']['name']);
    }

    private function sellLine(float $gross, float $discount, float $net, float $tax, float $total): TransactionSellLine
    {
        $line = new TransactionSellLine;
        $line->forceFill([
            'product_id' => 1,
            'parent_id' => null,
            'qyt' => 1,
            'unit_price' => $gross,
            'unit_price_before_discount' => $gross,
            'discount_amount' => $discount,
            'discount_type' => 'fixed',
            'total_before_vat' => $net,
            'tax_value' => $tax,
            'unit_price_inc_tax' => $total,
            'tax_rate_percent' => 15,
        ]);
        $line->setRelation('product', null);
        $line->setRelation('unitTransfer', null);

        return $line;
    }
}
