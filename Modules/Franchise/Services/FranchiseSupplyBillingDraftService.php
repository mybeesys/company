<?php

declare(strict_types=1);

namespace Modules\Franchise\Services;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Models\AccountingAccTransMapping;
use Modules\Accounting\Services\ContactAccountProvisioner;
use Modules\Accounting\Services\PurchaseJournalPoster;
use Modules\Accounting\Support\AccountingNote;
use Modules\Accounting\Utils\AccountingUtil;
use Modules\ClientsAndSuppliers\Models\Contact;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Models\FranchiseReferenceLink;
use Modules\Franchise\Models\FranchiseSupplyOrder;
use Modules\Franchise\Models\FranchiseSupplyOrderLine;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseReferenceTypes;
use Modules\Franchise\Support\FranchiseSupplyPricing;
use Modules\Franchise\Support\FranchiseSupplySettings;
use Modules\General\Models\Tax;
use Modules\General\Models\Transaction;
use Modules\General\Models\TransactionePurchasesLine;
use Modules\General\Models\TransactionSellLine;
use Modules\General\Utils\TransactionUtils;
use Modules\Inventory\Services\InventoryCostingService;
use Modules\Product\Models\Product;
use Modules\Sales\Support\TransactionPurpose;
use Modules\Sales\Utils\SalesUtile;
use Modules\Zatca\Services\ZatcaAutoSyncService;

/**
 * Posts a final grantor sales invoice and a final franchisee purchase invoice
 * for a franchise supply order — journals, payments, and inventory follow the
 * normal sell / purchase paths.
 */
final class FranchiseSupplyBillingDraftService
{
    public const DOC_SELL = 'transaction_sell';

    public const DOC_PURCHASE = 'transaction_purchases';

    public function __construct(
        private readonly FranchisePartyGuard $parties,
        private readonly FranchiseSupplyUnitResolver $units,
        private readonly FranchiseAuditLogger $audit,
    ) {}

    /**
     * Idempotent: final sell (grantor→franchisee) + final purchase (franchisee←grantor).
     *
     * @return array{sell:?Transaction, purchase:?Transaction, parties:array<string, mixed>, created:bool}
     */
    public function ensureDraftDocuments(
        FranchiseSupplyOrder $order,
        string $moment,
        ?object $actor = null,
    ): array {
        return $this->ensurePostedDocuments($order, $moment, $actor);
    }

    /**
     * @return array{sell:?Transaction, purchase:?Transaction, parties:array<string, mixed>, created:bool}
     */
    public function ensurePostedDocuments(
        FranchiseSupplyOrder $order,
        string $moment,
        ?object $actor = null,
        array $extras = [],
    ): array {
        return DB::transaction(function () use ($order, $moment, $actor, $extras) {
            $locked = FranchiseSupplyOrder::query()->lockForUpdate()->findOrFail($order->id);
            $locked->load('lines');

            $this->assertReadyToPost($locked);
            $partyPayload = $this->parties->assertSupplyParties($locked);

            if ($this->hasCompleteBillingLink($locked) && $this->invoicesAreFinal($locked)) {
                return [
                    'sell' => $this->findTxn((int) $locked->billing_document_id),
                    'purchase' => $this->findTxn((int) ($locked->billing_purchase_document_id ?? 0)),
                    'parties' => $partyPayload,
                    'created' => false,
                ];
            }

            $linePayloads = $this->buildLinePayloads($locked, $moment);
            if ($linePayloads === []) {
                throw ValidationException::withMessages([
                    'lines' => __('franchise::lang.supply_billing_no_billable_qty'),
                ]);
            }

            $grantorEstablishmentId = $this->resolveGrantorEstablishmentId();
            $franchiseeEstablishmentId = (int) $locked->establishment_id;
            if ($franchiseeEstablishmentId <= 0) {
                throw ValidationException::withMessages([
                    'establishment_id' => __('franchise::lang.supply_establishment_mismatch'),
                ]);
            }

            $totals = $this->sumTotals($linePayloads);
            $notice = __('franchise::lang.supply_billing_invoice_notice', ['ref' => $locked->reference_no]);
            $userNote = trim((string) ($extras['invoice_note'] ?? ''));
            $note = $userNote !== '' ? $userNote : __('franchise::lang.supply_billing_invoice_note', [
                'ref' => $locked->reference_no,
                'moment' => __('franchise::lang.supply_billing_moment_'.$moment),
            ]);
            $additionalNotes = $extras['additionalNotes'] ?? null;
            $actorId = (int) ($actor->id ?? Auth::id() ?? $locked->created_by ?? 0);
            if ($actorId <= 0) {
                $actorId = 1;
            }
            // Supply invoices are always credit: AR/AP stay on the party current accounts
            // until a later customer receipt, supplier voucher, or accounting voucher.
            $invoiceType = 'due';
            $now = now()->toDateString();

            $sell = $this->linkedSell($locked);
            if (! $sell) {
                $sell = Transaction::create([
                    'type' => 'sell',
                    'status' => 'final',
                    'purpose' => TransactionPurpose::FRANCHISE_SUPPLY,
                    'invoice_type' => $invoiceType,
                    'payment_status' => 'due',
                    'contact_id' => (int) $partyPayload['customer_contact_id'],
                    'establishment_id' => $grantorEstablishmentId,
                    'ref_no' => SalesUtile::generateReferenceNumber('sell'),
                    'transaction_date' => $now,
                    'due_date' => $now,
                    'created_by' => $actorId,
                    'total_before_tax' => $totals['net'],
                    'totalAfterDiscount' => $totals['net'],
                    'tax_amount' => $totals['vat'],
                    'final_total' => $totals['gross'],
                    'discount_amount' => 0,
                    'notice' => $notice,
                    'description' => $note,
                ]);
                $this->writeSellLines($sell, $linePayloads);
            } elseif ($sell->isDraft()) {
                $sell->fill([
                    'status' => 'final',
                    'invoice_type' => $invoiceType,
                    'payment_status' => 'due',
                    'total_before_tax' => $totals['net'],
                    'totalAfterDiscount' => $totals['net'],
                    'tax_amount' => $totals['vat'],
                    'final_total' => $totals['gross'],
                    'notice' => $notice,
                    'description' => $note,
                ])->save();
                TransactionSellLine::where('transaction_id', $sell->id)->delete();
                $this->writeSellLines($sell, $linePayloads);
            }

            $purchase = $this->linkedPurchase($locked);
            if (! $purchase) {
                $purchase = Transaction::create([
                    'type' => 'purchases',
                    'status' => 'final',
                    'purpose' => TransactionPurpose::FRANCHISE_SUPPLY,
                    'invoice_type' => $invoiceType,
                    'payment_status' => 'due',
                    'contact_id' => (int) $partyPayload['supplier_contact_id'],
                    'establishment_id' => $franchiseeEstablishmentId,
                    'ref_no' => SalesUtile::generateReferenceNumber('purchases'),
                    'transaction_date' => $now,
                    'due_date' => $now,
                    'created_by' => $actorId,
                    'total_before_tax' => $totals['net'],
                    'totalAfterDiscount' => $totals['net'],
                    'tax_amount' => $totals['vat'],
                    'final_total' => $totals['gross'],
                    'discount_amount' => 0,
                    'notice' => $notice,
                    'description' => $note,
                ]);
                $this->writePurchaseLines($purchase, $linePayloads);
            } elseif ($purchase->isDraft()) {
                $purchase->fill([
                    'status' => 'final',
                    'invoice_type' => $invoiceType,
                    'payment_status' => 'due',
                    'total_before_tax' => $totals['net'],
                    'totalAfterDiscount' => $totals['net'],
                    'tax_amount' => $totals['vat'],
                    'final_total' => $totals['gross'],
                    'notice' => $notice,
                    'description' => $note,
                ])->save();
                TransactionePurchasesLine::where('transaction_id', $purchase->id)->delete();
                $this->writePurchaseLines($purchase, $linePayloads);
            }

            $this->postSellLikeNormal($sell->fresh(['sell_lines', 'client']), $locked, $actorId, $additionalNotes);
            $this->postPurchaseLikeNormal($purchase->fresh(['purchases_lines', 'client']), $locked, $actorId, $additionalNotes);

            $locked->billing_document_type = self::DOC_SELL;
            $locked->billing_document_id = (int) $sell->id;
            if ($this->hasPurchaseBillingColumns()) {
                $locked->billing_purchase_document_type = self::DOC_PURCHASE;
                $locked->billing_purchase_document_id = (int) $purchase->id;
            }
            $locked->billing_status = 'posted';
            $locked->save();

            $this->audit->record(
                entityType: 'franchise_supply_orders',
                event: FranchiseAuditEvents::BILLING_POSTED,
                entityId: (int) $locked->id,
                newValues: [
                    'moment' => $moment,
                    'sell_transaction_id' => (int) $sell->id,
                    'purchase_transaction_id' => (int) $purchase->id,
                    'invoice_type' => $invoiceType,
                    'journals_posted' => true,
                    'inventory_posted' => true,
                ],
                franchiseId: (int) $locked->franchise_company_id,
                establishmentId: (int) $locked->establishment_id,
                actorId: $actorId,
            );

            return [
                'sell' => $sell->fresh(),
                'purchase' => $purchase->fresh(),
                'parties' => $this->parties->describe($locked),
                'created' => true,
            ];
        });
    }

    public function queueZatcaForOrder(FranchiseSupplyOrder $order): void
    {
        $sellId = (int) ($order->billing_document_id ?? 0);
        if ($sellId <= 0) {
            return;
        }

        try {
            app(ZatcaAutoSyncService::class)->queueIfInstant($sellId);
        } catch (\Throwable) {
            // Existing sell path also never fails invoice create on ZATCA dispatch.
        }
    }

    public function assertReadyToPost(FranchiseSupplyOrder $order): void
    {
        $customer = Contact::find($order->customer_contact_id);
        $this->ensurePartyLedger(
            $customer,
            'customer_contact_id',
            __('sales::lang.contact_missing_accounting_account')
        );

        $supplier = Contact::find($order->supplier_contact_id);
        $this->ensurePartyLedger(
            $supplier,
            'supplier_contact_id',
            __('purchases::lang.contact_missing_accounting_account')
        );
    }

    private function ensurePartyLedger(?Contact $contact, string $field, string $fallbackMessage): void
    {
        if (! $contact) {
            throw ValidationException::withMessages([$field => $fallbackMessage]);
        }

        ContactAccountProvisioner::ensureLinked($contact);
        $contact->refresh();

        if (! $contact->account_id) {
            throw ValidationException::withMessages([$field => $fallbackMessage]);
        }
    }

    /**
     * Supply submit no longer requires cash/due collection accounts.
     * Party current-account ledgers are provisioned at posting time.
     */
    public function assertFranchiseePaymentAccountsReady(FranchiseSupplyOrder $order): void
    {
        unset($order);
    }

    public function hasCompleteBillingLink(FranchiseSupplyOrder $order): bool
    {
        if (! $order->hasBillingLink()) {
            return false;
        }
        if (! Schema::hasColumn($order->getTable(), 'billing_purchase_document_id')) {
            return true;
        }

        return $order->hasPurchaseBillingLink();
    }

    private function invoicesAreFinal(FranchiseSupplyOrder $order): bool
    {
        $sell = $this->linkedSell($order);
        $purchase = $this->linkedPurchase($order);
        if (! $sell || ! $purchase) {
            return false;
        }

        return Transaction::isFinalizedStatus($sell->status)
            && Transaction::isFinalizedStatus($purchase->status);
    }

    private function postSellLikeNormal(Transaction $sell, FranchiseSupplyOrder $order, ?int $actorId, mixed $additionalNotes = null): void
    {
        unset($order);
        $paidOn = Carbon::parse($sell->transaction_date ?? now())->format('Y-m-d H:i:s');
        $request = Request::create('/', 'POST', [
            'invoice_type' => 'due',
            'client_id' => $sell->contact_id,
            'paid_amount' => 0,
            'amount' => 0,
            'created_by' => $actorId,
            'payment_on' => $paidOn,
            'pament_on' => $paidOn,
            'additionalNotes' => $additionalNotes,
        ]);

        app(InventoryCostingService::class)->processTransaction($sell);
        $paymentStub = (object) [
            'id' => null,
            'amount' => (float) $sell->final_total,
            'account_id' => null,
            'paid_on' => $paidOn,
            'created_by' => $actorId ?? $sell->created_by,
            'transaction_id' => $sell->id,
            'payment_for' => $sell->contact_id,
        ];
        // Zero collection accounts force Dr franchisee customer AR, never a cash/bank GL.
        (new AccountingUtil)->accounts_route($paymentStub, $sell, 0, 0, $request);
        (new TransactionUtils)->updatePaymentStatus($sell->id, $sell->final_total);
    }

    private function postPurchaseLikeNormal(Transaction $purchase, FranchiseSupplyOrder $order, ?int $actorId, mixed $additionalNotes = null): void
    {
        unset($order);
        $paidOn = Carbon::parse($purchase->transaction_date ?? now())->format('Y-m-d H:i:s');
        $request = Request::create('/', 'POST', [
            'invoice_type' => 'due',
            'paid_amount' => 0,
            'amount' => 0,
            'created_by' => $actorId,
            'payment_on' => $paidOn,
            'pament_on' => $paidOn,
            'additionalNotes' => $additionalNotes,
        ]);

        app(InventoryCostingService::class)->processTransaction($purchase);

        $accountUtil = new AccountingUtil;
        $accTransMapping = new AccountingAccTransMapping;
        $accTransMapping->ref_no = $accountUtil->generateReferenceNumber('journal_entry');
        $accTransMapping->note = AccountingNote::forTransactionType('purchases', $purchase);
        $accTransMapping->type = 'journal_entry';
        $accTransMapping->created_by = $actorId ?? $purchase->created_by;
        $accTransMapping->is_manual = 0;
        $accTransMapping->operation_date = $paidOn;
        $accTransMapping->save();

        $transactionPayment = (object) [
            'id' => null,
            'amount' => (float) $purchase->final_total,
            'account_id' => null,
            'paid_on' => $paidOn,
            'created_by' => $actorId ?? $purchase->created_by,
            'transaction_id' => $purchase->id,
            'payment_for' => $purchase->contact_id,
        ];

        // Due purchase: Dr purchases + input VAT, Cr grantor supplier AP. No cash settlement.
        app(PurchaseJournalPoster::class)->postPurchase(
            $purchase,
            $transactionPayment,
            (int) $accTransMapping->id,
            $request,
            null
        );

        (new TransactionUtils)->updatePaymentStatus($purchase->id, $purchase->final_total);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function writeSellLines(Transaction $sell, array $lines): void
    {
        foreach ($lines as $line) {
            TransactionSellLine::create([
                'transaction_id' => $sell->id,
                'product_id' => $line['sell_product_id'],
                'qyt' => $line['qty'],
                'unit_id' => $line['unit_id'],
                'unit_price_before_discount' => $line['unit_price'],
                'unit_price' => $line['unit_price'],
                'discount_amount' => 0,
                'unit_price_inc_tax' => $line['gross'],
                'tax_id' => $line['tax_id'],
                'tax_value' => $line['vat'],
                'total_before_vat' => $line['net'],
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function writePurchaseLines(Transaction $purchase, array $lines): void
    {
        foreach ($lines as $line) {
            TransactionePurchasesLine::create([
                'transaction_id' => $purchase->id,
                'product_id' => $line['purchase_product_id'],
                'qyt' => $line['qty'],
                'unit_id' => $line['unit_id'],
                'unit_price_before_discount' => $line['unit_price'],
                'unit_price' => $line['unit_price'],
                'discount_amount' => 0,
                'unit_price_inc_tax' => $line['gross'],
                'tax_id' => $line['tax_id'],
                'tax_value' => $line['vat'],
                'total_before_vat' => $line['net'],
            ]);
        }
    }

    private function resolveTaxId(float $rate, ?Product $product): ?int
    {
        if ($rate <= 0) {
            return null;
        }
        if ($product?->tax_id) {
            return (int) $product->tax_id;
        }
        $tax = Tax::query()->where('amount', $rate)->orderByDesc('default')->first();

        return $tax?->id;
    }

    private function linkedSell(FranchiseSupplyOrder $order): ?Transaction
    {
        return $this->findTxn((int) ($order->billing_document_id ?? 0));
    }

    private function linkedPurchase(FranchiseSupplyOrder $order): ?Transaction
    {
        return $this->findTxn((int) ($order->billing_purchase_document_id ?? 0));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildLinePayloads(FranchiseSupplyOrder $order, string $moment): array
    {
        $out = [];
        $settings = FranchiseSupplySettings::for((int) $order->franchise_company_id);

        foreach ($order->lines as $line) {
            $qty = FranchiseSupplyUnitResolver::billableQty(
                (float) $line->requested_qty,
                $line->approved_qty !== null ? (float) $line->approved_qty : null,
                (float) $line->shipped_qty,
                (float) $line->received_qty,
                $moment,
            );
            if ($qty <= 0) {
                continue;
            }

            [$sellProductId, $purchaseProductId] = $this->resolveProductPair($line, (int) $order->franchise_company_id);
            $resolved = $this->units->resolveForProduct($sellProductId, $line->unit_id, allowMissing: false);
            $product = Product::query()->find($sellProductId);
            $priced = FranchiseSupplyPricing::resolveUnitPrice(
                $line->unit_cost,
                $product?->price,
                $product?->cost,
                (bool) $settings['supply_copy_supplier_cost'],
            );
            $unitPrice = (float) $priced['unit_price'];
            $taxed = FranchiseSupplyPricing::lineTaxBreakdown(
                $qty,
                $unitPrice,
                (float) ($line->tax_rate ?? 0),
                (bool) ($line->tax_inclusive ?? false)
            );

            $out[] = [
                'sell_product_id' => $sellProductId,
                'purchase_product_id' => $purchaseProductId,
                'unit_id' => (int) $resolved['unit_id'],
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'net' => $taxed['net'],
                'vat' => $taxed['vat'],
                'gross' => $taxed['gross'],
                'tax_id' => $this->resolveTaxId((float) ($line->tax_rate ?? 0), $product),
            ];
        }

        return $out;
    }

    /**
     * @return array{0:int,1:int}
     */
    private function resolveProductPair(FranchiseSupplyOrderLine $line, int $franchiseCompanyId): array
    {
        $sellId = (int) $line->product_id;
        $purchaseId = (int) $line->product_id;

        $link = null;
        if ($line->reference_link_id) {
            $link = FranchiseReferenceLink::query()->find((int) $line->reference_link_id);
        }
        if (! $link) {
            $link = FranchiseReferenceLink::query()
                ->where('franchise_id', $franchiseCompanyId)
                ->where('link_type', FranchiseReferenceTypes::PRODUCT)
                ->where(function ($q) use ($sellId) {
                    $q->where('source_id', $sellId)->orWhere('target_id', $sellId);
                })
                ->first();
        }

        if ($link) {
            if ((int) $link->source_id > 0) {
                $sellId = (int) $link->source_id;
            }
            if ((int) $link->target_id > 0) {
                $purchaseId = (int) $link->target_id;
            }
        }

        return [$sellId, $purchaseId];
    }

    /**
     * @param  list<array{net:float, vat:float, gross:float}>  $lines
     * @return array{net:float, vat:float, gross:float}
     */
    private function sumTotals(array $lines): array
    {
        $net = 0.0;
        $vat = 0.0;
        $gross = 0.0;
        foreach ($lines as $line) {
            $net += (float) $line['net'];
            $vat += (float) $line['vat'];
            $gross += (float) $line['gross'];
        }

        return [
            'net' => round($net, 2),
            'vat' => round($vat, 2),
            'gross' => round($gross, 2),
        ];
    }

    private function resolveGrantorEstablishmentId(): int
    {
        $query = Establishment::query()->withoutGlobalScopes();
        $id = (clone $query)
            ->where(function ($q) {
                $q->whereNull('franchise_id')->orWhere('franchise_id', 0);
            })
            ->when(Schema::hasColumn('est_establishments', 'is_active'), fn ($q) => $q->where('is_active', 1))
            ->orderByDesc('is_main')
            ->value('id');

        if (! $id) {
            throw ValidationException::withMessages([
                'establishment_id' => __('franchise::lang.supply_billing_grantor_establishment_missing'),
            ]);
        }

        return (int) $id;
    }

    private function findTxn(int $id): ?Transaction
    {
        if ($id <= 0) {
            return null;
        }

        return Transaction::query()->withoutGlobalScopes()->find($id);
    }

    private function hasPurchaseBillingColumns(): bool
    {
        try {
            return Schema::hasColumn('franchise_supply_orders', 'billing_purchase_document_id');
        } catch (\Throwable) {
            return false;
        }
    }
}
