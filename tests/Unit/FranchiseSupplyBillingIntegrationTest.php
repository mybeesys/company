<?php

namespace Tests\Unit;

use Modules\Franchise\Models\FranchiseSupplyOrder;
use Modules\Franchise\Services\FranchiseFeeSalesBasisService;
use Modules\Franchise\Services\FranchisePartyGuard;
use Modules\Franchise\Services\FranchiseSupplyBillingDraftService;
use Modules\Franchise\Services\FranchiseSupplyUnitResolver;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchisePartyRoles;
use Modules\Sales\Support\TransactionPurpose;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class FranchiseSupplyBillingIntegrationTest extends TestCase
{
    public function test_party_roles_distinguish_grantor_and_franchisee(): void
    {
        $labels = FranchisePartyRoles::labels();

        $this->assertSame(FranchisePartyRoles::GRANTOR_AS_SUPPLIER, $labels['grantor']['commercial_role']);
        $this->assertSame(FranchisePartyRoles::FRANCHISEE_AS_CUSTOMER, $labels['franchisee']['commercial_role']);
        $this->assertStringContainsString('Grantor', $labels['grantor']['label_en']);
        $this->assertStringContainsString('Franchisee', $labels['franchisee']['label_en']);
        $this->assertStringContainsString('المانح', $labels['grantor']['label_ar']);
        $this->assertStringContainsString('الممنوح', $labels['franchisee']['label_ar']);
    }

    public function test_party_guard_accepts_customer_and_supplier_types(): void
    {
        $guard = new FranchisePartyGuard;
        $customer = (object) ['business_type' => 'customer'];
        $supplier = (object) ['business_type' => 'supplier'];
        $bogus = (object) ['business_type' => 'employee'];

        $this->assertTrue($guard->contactLooksLikeCustomer($this->asContact($customer)));
        $this->assertTrue($guard->contactLooksLikeSupplier($this->asContact($supplier)));
        $this->assertFalse($guard->contactLooksLikeCustomer($this->asContact($bogus)));
        $this->assertFalse($guard->contactLooksLikeSupplier($this->asContact($bogus)));
    }

    public function test_billable_qty_respects_moment_and_rounding(): void
    {
        $this->assertSame(8.0, FranchiseSupplyUnitResolver::billableQty(10, 8, 0, 0, 'approval'));
        $this->assertSame(7.5, FranchiseSupplyUnitResolver::billableQty(10, 8, 7.5, 0, 'shipment'));
        $this->assertSame(7.0, FranchiseSupplyUnitResolver::billableQty(10, 8, 7.5, 7, 'receipt'));
        $this->assertSame(7.5, FranchiseSupplyUnitResolver::billableQty(10, 8, 7.5, 0, 'receipt'));
        $this->assertSame(0.0, FranchiseSupplyUnitResolver::billableQty(10, 0, 0, 0, 'approval'));
        $this->assertSame(1.2346, FranchiseSupplyUnitResolver::billableQty(1.23456, null, 0, 0, 'approval'));
    }

    public function test_transaction_purpose_franchise_supply_is_stable_and_not_pos_standard(): void
    {
        $this->assertSame('franchise_supply', TransactionPurpose::FRANCHISE_SUPPLY);
        $this->assertSame(TransactionPurpose::FRANCHISE_SUPPLY, TransactionPurpose::normalize('franchise_supply'));
        $this->assertTrue(TransactionPurpose::isFranchiseSupply('franchise_supply'));
        $this->assertTrue(TransactionPurpose::isFranchiseSupply((object) ['purpose' => 'franchise_supply']));
        $this->assertFalse(TransactionPurpose::isFranchiseSupply('standard'));
        $this->assertNotSame(TransactionPurpose::STANDARD, TransactionPurpose::normalize('franchise_supply'));
    }

    public function test_fee_basis_excludes_franchise_supply_purpose(): void
    {
        $svc = new FranchiseFeeSalesBasisService;
        $method = new ReflectionMethod(FranchiseFeeSalesBasisService::class, 'exclusionReason');
        $method->setAccessible(true);

        $reason = $method->invoke($svc, (object) [
            'purpose' => TransactionPurpose::FRANCHISE_SUPPLY,
            'status' => 'final',
        ], [
            'exclude_cancelled' => true,
            'exclude_internal_consumption' => true,
        ]);

        $this->assertSame('franchise_supply', $reason);

        $pos = $method->invoke($svc, (object) [
            'purpose' => TransactionPurpose::STANDARD,
            'status' => 'final',
        ], [
            'exclude_cancelled' => true,
            'exclude_internal_consumption' => true,
        ]);
        $this->assertNull($pos);
    }

    public function test_billing_draft_service_document_constants_and_wiring(): void
    {
        $this->assertSame('transaction_sell', FranchiseSupplyBillingDraftService::DOC_SELL);
        $this->assertSame('transaction_purchases', FranchiseSupplyBillingDraftService::DOC_PURCHASE);

        $serviceSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseSupplyBillingDraftService.php');
        $this->assertStringContainsString("TransactionPurpose::FRANCHISE_SUPPLY", $serviceSrc);
        $this->assertStringContainsString("'status' => 'final'", $serviceSrc);
        $this->assertStringContainsString('TransactionSellLine::create', $serviceSrc);
        $this->assertStringContainsString('TransactionePurchasesLine::create', $serviceSrc);
        $this->assertStringContainsString('lockForUpdate', $serviceSrc);
        $this->assertStringContainsString('supply_billing_invoice_note', $serviceSrc);
        $this->assertStringContainsString('supply_billing_invoice_notice', $serviceSrc);
        $this->assertStringNotContainsString("'Franchise supply '", $serviceSrc);
        $this->assertStringContainsString('accounts_route', $serviceSrc);
        $this->assertStringContainsString('PurchaseJournalPoster', $serviceSrc);
        $this->assertStringNotContainsString('createOrUpdatePaymentLines', $serviceSrc);
        $this->assertStringContainsString("accounts_route(\$paymentStub, \$sell, 0, 0, \$request)", $serviceSrc);
        $this->assertStringContainsString("'invoice_type' => 'due'", $serviceSrc);
        $this->assertStringContainsString("'payment_status' => 'due'", $serviceSrc);
        $this->assertStringContainsString('InventoryCostingService', $serviceSrc);
        $this->assertStringContainsString('ZatcaAutoSyncService', $serviceSrc);
        $this->assertStringContainsString('assertReadyToPost', $serviceSrc);
        $this->assertStringContainsString('ContactAccountProvisioner', $serviceSrc);
        $this->assertStringContainsString('ensurePartyLedger', $serviceSrc);
        $this->assertStringNotContainsString('_approve_additional_notes', $serviceSrc);

        $orderSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseSupplyOrderService.php');
        $this->assertStringContainsString('use ($order, $approvals, $actor, $settings, $before, $billing)', $orderSrc);
        $this->assertStringContainsString('syncBillingDraftsOutsideTransaction', $orderSrc);
        $this->assertStringContainsString('FranchiseSupplyBillingDraftService', $orderSrc);
        $this->assertStringContainsString('FranchisePartyGuard', $orderSrc);
        $this->assertStringContainsString('FranchiseSupplyUnitResolver', $orderSrc);
        $this->assertStringContainsString('BILLING_BLOCKED', $orderSrc);

        $controllerSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Http/Controllers/FranchiseSupplyOrderController.php');
        $this->assertStringContainsString("partiesPayload", $controllerSrc);
        $this->assertStringContainsString("billingPayload", $controllerSrc);
    }

    public function test_supply_order_model_tracks_purchase_billing_link(): void
    {
        $order = new FranchiseSupplyOrder;
        $order->billing_document_type = null;
        $order->billing_document_id = null;
        $this->assertFalse($order->hasBillingLink());
        $this->assertFalse($order->hasPurchaseBillingLink());

        $order->billing_document_type = FranchiseSupplyBillingDraftService::DOC_SELL;
        $order->billing_document_id = 10;
        $order->billing_purchase_document_type = FranchiseSupplyBillingDraftService::DOC_PURCHASE;
        $order->billing_purchase_document_id = 11;
        $this->assertTrue($order->hasBillingLink());
        $this->assertTrue($order->hasPurchaseBillingLink());
    }

    public function test_audit_events_cover_billing_lifecycle(): void
    {
        $this->assertSame('billing_draft_linked', FranchiseAuditEvents::BILLING_DRAFT_LINKED);
        $this->assertSame('billing_posted', FranchiseAuditEvents::BILLING_POSTED);
        $this->assertSame('billing_blocked', FranchiseAuditEvents::BILLING_BLOCKED);
    }

    public function test_lang_covers_party_and_billing_guards(): void
    {
        $en = include dirname(__DIR__, 2).'/Modules/Franchise/resources/lang/en/lang.php';
        $ar = include dirname(__DIR__, 2).'/Modules/Franchise/resources/lang/ar/lang.php';

        foreach ([
            'supply_party_contacts_required',
            'supply_party_contacts_must_differ',
            'supply_unit_missing',
            'supply_billing_no_billable_qty',
            'supply_billing_grantor_establishment_missing',
            'supply_parties_grantor',
            'supply_parties_franchisee',
            'supply_parties_supplier_contact',
            'supply_parties_customer_contact',
            'supply_billing_sell_draft',
            'supply_billing_purchase_draft',
            'supply_billing_not_linked',
            'supply_billing_document_id',
            'supply_billing_posted',
            'supply_invoice_type_required',
            'supply_grantor_account_required',
            'supply_franchisee_account_required',
            'supply_grantor_collection_account',
            'supply_franchisee_cash_account',
            'supply_franchisee_cash_account_required',
            'supply_franchisee_due_account_required',
            'supply_paid_exceeds_total',
            'supply_billing_credit_notice',
            'supply_settlement_title',
            'supply_settlement_hint',
            'supply_collect_customer_receipt',
            'supply_pay_supplier_voucher',
            'supply_collect_receipt_voucher',
            'supply_pay_payment_voucher',
            'supply_open_customer_receipts',
            'supply_open_supplier_vouchers',
        ] as $key) {
            $this->assertArrayHasKey($key, $en);
            $this->assertArrayHasKey($key, $ar);
            $this->assertNotSame('', $en[$key]);
            $this->assertNotSame('', $ar[$key]);
        }
    }

    public function test_migration_adds_purchase_billing_columns(): void
    {
        $path = dirname(__DIR__, 2).'/Modules/Franchise/database/migrations/tenant/2026_12_01_010000_add_purchase_billing_to_franchise_supply_orders.php';
        $this->assertFileExists($path);
        $src = file_get_contents($path);
        $this->assertStringContainsString('billing_purchase_document_type', $src);
        $this->assertStringContainsString('billing_purchase_document_id', $src);
    }

    public function test_migration_adds_collection_account_columns(): void
    {
        $path = dirname(__DIR__, 2).'/Modules/Franchise/database/migrations/tenant/2026_12_19_120000_add_supply_billing_accounts_to_franchise_supply_orders.php';
        $this->assertFileExists($path);
        $src = file_get_contents($path);
        $this->assertStringContainsString('invoice_type', $src);
        $this->assertStringContainsString('grantor_collection_account_id', $src);
        $this->assertStringContainsString('franchisee_purchase_account_id', $src);
    }

    public function test_controller_posts_credit_invoices_and_exposes_settlement_paths(): void
    {
        $controllerSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Http/Controllers/FranchiseSupplyOrderController.php');
        $this->assertStringNotContainsString("'invoice_type' => 'required|in:cash,due,credit'", $controllerSrc);
        $this->assertStringContainsString("'invoice_type' => 'due'", $controllerSrc);
        $this->assertStringContainsString('opsForGrantorUi', $controllerSrc);
        $createSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/resources/views/supply/create.blade.php');
        $this->assertStringNotContainsString('create-cash-account', $createSrc);
        $this->assertStringNotContainsString('create-due-account', $createSrc);
        $this->assertStringContainsString('supply_billing_credit_notice', $createSrc);
        $this->assertStringContainsString('x-form.field-hint', $createSrc);
        $showSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/resources/views/supply/show.blade.php');
        $this->assertStringContainsString('x-form.field-hint', $showSrc);
        $this->assertStringNotContainsString('action-paid-amount', $showSrc);
        $this->assertStringNotContainsString('action-invoice-type', $showSrc);
        $this->assertStringContainsString('supply-approve-notes', $showSrc);
        $this->assertStringContainsString('supply-approve-attachments', $showSrc);
        $this->assertStringContainsString('supply-settlement-panel', $showSrc);
        $this->assertStringContainsString('supply_collect_customer_receipt', $showSrc);
        $this->assertStringContainsString('supply_pay_supplier_voucher', $showSrc);
        $this->assertStringContainsString('supply_collect_receipt_voucher', $showSrc);
        $this->assertStringContainsString('supply_pay_payment_voucher', $showSrc);
        $this->assertStringContainsString('fs-zatca-notice', $showSrc);
        $this->assertStringContainsString('dz-message needsclick', $showSrc);
        $this->assertStringContainsString('ki-file-up', $showSrc);
        $this->assertStringContainsString('supply-approve-dropzone', $showSrc);

        $orderSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseSupplyOrderService.php');
        $this->assertStringContainsString('settlementPayload', $orderSrc);
        $this->assertStringContainsString("create-receipts", $orderSrc);
        $this->assertStringContainsString("create-suppliers-receipts", $orderSrc);
        $this->assertStringContainsString("'invoice_type' => 'due'", file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Http/Controllers/FranchiseSupplyOrderController.php'));

        $receiptsSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Sales/Http/Controllers/ReceiptsController.php');
        $this->assertStringContainsString('formDefaultsFromInvoiceQuery', $receiptsSrc);
        $this->assertStringContainsString('Transaction::finalizedStatuses()', $receiptsSrc);
        $supplierSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Purchases/Http/Controllers/SuppliersReceiptsController.php');
        $this->assertStringContainsString('formDefaultsFromInvoiceQuery', $supplierSrc);
        $receiptVoucherSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Accounting/resources/views/receipt-vouchers/index.blade.php');
        $this->assertStringContainsString('prefillReceiptVoucherFromQuery', $receiptVoucherSrc);
        $paymentVoucherSrc = file_get_contents(dirname(__DIR__, 2).'/Modules/Accounting/resources/views/payment-vouchers/index.blade.php');
        $this->assertStringContainsString('prefillPaymentVoucherFromQuery', $paymentVoucherSrc);
    }

    /**
     * @param  object{business_type?:string}  $obj
     */
    private function asContact(object $obj): \Modules\ClientsAndSuppliers\Models\Contact
    {
        $contact = new \Modules\ClientsAndSuppliers\Models\Contact;
        $contact->business_type = $obj->business_type ?? null;

        return $contact;
    }
}
