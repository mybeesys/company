<?php

declare(strict_types=1);

namespace Modules\Franchise\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Models\FranchiseReferenceLink;
use Modules\Franchise\Models\FranchiseSupplyOrder;
use Modules\Franchise\Models\FranchiseSupplyOrderLine;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseReferenceTypes;
use Modules\Franchise\Support\FranchiseSupplyPricing;
use Modules\Franchise\Support\FranchiseSupplySettings;
use Modules\Product\Models\Product;
use Modules\General\Models\Transaction;
use Modules\General\Models\TransactionePurchasesLine;
use Modules\General\Models\TransactionSellLine;
use Modules\Sales\Support\TransactionPurpose;
use Modules\Sales\Utils\SalesUtile;

/**
 * Creates My Bee draft sell + draft purchase transactions for franchise supply.
 * Never finalizes invoices or posts journals — that stays on the normal sell/purchase paths.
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
     * Idempotent: links draft sell (grantor→franchisee) + draft purchase (franchisee←grantor).
     *
     * @return array{sell:?Transaction, purchase:?Transaction, parties:array<string, mixed>, created:bool}
     */
    public function ensureDraftDocuments(
        FranchiseSupplyOrder $order,
        string $moment,
        ?object $actor = null,
    ): array {
        $order->refresh();
        $order->loadMissing('lines');

        if ($this->hasCompleteBillingLink($order)) {
            return [
                'sell' => $this->findTxn((int) $order->billing_document_id),
                'purchase' => $this->findTxn((int) ($order->billing_purchase_document_id ?? 0)),
                'parties' => $this->parties->describe($order),
                'created' => false,
            ];
        }

        $partyPayload = $this->parties->assertSupplyParties($order);
        $grantorEstablishmentId = $this->resolveGrantorEstablishmentId();
        $franchiseeEstablishmentId = (int) $order->establishment_id;
        if ($franchiseeEstablishmentId <= 0) {
            throw ValidationException::withMessages([
                'establishment_id' => __('franchise::lang.supply_establishment_mismatch'),
            ]);
        }

        $linePayloads = $this->buildLinePayloads($order, $moment);
        if ($linePayloads === []) {
            throw ValidationException::withMessages([
                'lines' => __('franchise::lang.supply_billing_no_billable_qty'),
            ]);
        }

        $totals = $this->sumTotals($linePayloads);
        $actorId = (int) ($actor->id ?? auth()->id() ?? $order->created_by ?? 0);
        if ($actorId <= 0) {
            $actorId = 1;
        }

        return DB::transaction(function () use (
            $order,
            $partyPayload,
            $grantorEstablishmentId,
            $franchiseeEstablishmentId,
            $linePayloads,
            $totals,
            $actorId,
            $moment,
        ) {
            $locked = FranchiseSupplyOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($this->hasCompleteBillingLink($locked)) {
                return [
                    'sell' => $this->findTxn((int) $locked->billing_document_id),
                    'purchase' => $this->findTxn((int) ($locked->billing_purchase_document_id ?? 0)),
                    'parties' => $partyPayload,
                    'created' => false,
                ];
            }

            $momentLabel = __('franchise::lang.supply_billing_moment_'.$moment);
            $note = __('franchise::lang.supply_billing_invoice_note', [
                'ref' => $locked->reference_no,
                'moment' => $momentLabel,
            ]);
            $notice = __('franchise::lang.supply_billing_invoice_notice', [
                'ref' => $locked->reference_no,
            ]);

            $sell = $this->createDraftSell(
                customerContactId: (int) $partyPayload['customer_contact_id'],
                establishmentId: $grantorEstablishmentId,
                lines: $linePayloads,
                totals: $totals,
                actorId: $actorId,
                note: $note,
                notice: $notice,
            );

            $purchase = $this->createDraftPurchase(
                supplierContactId: (int) $partyPayload['supplier_contact_id'],
                establishmentId: $franchiseeEstablishmentId,
                lines: $linePayloads,
                totals: $totals,
                actorId: $actorId,
                note: $note,
                notice: $notice,
            );

            $locked->billing_status = 'draft_pending';
            $locked->billing_document_type = self::DOC_SELL;
            $locked->billing_document_id = $sell->id;
            if ($this->hasPurchaseBillingColumns()) {
                $locked->billing_purchase_document_type = self::DOC_PURCHASE;
                $locked->billing_purchase_document_id = $purchase->id;
            }
            $locked->save();

            $this->audit->record(
                entityType: 'franchise_supply_orders',
                event: FranchiseAuditEvents::BILLING_DRAFT_LINKED,
                entityId: (int) $locked->id,
                newValues: [
                    'billing_status' => $locked->billing_status,
                    'billing_document_type' => $locked->billing_document_type,
                    'billing_document_id' => $locked->billing_document_id,
                    'billing_purchase_document_type' => $locked->billing_purchase_document_type ?? null,
                    'billing_purchase_document_id' => $locked->billing_purchase_document_id ?? null,
                    'sell_ref_no' => $sell->ref_no,
                    'purchase_ref_no' => $purchase->ref_no,
                    'purpose' => TransactionPurpose::FRANCHISE_SUPPLY,
                    'parties' => $partyPayload,
                    'moment' => $moment,
                    'journal_posted' => false,
                    'payments_created' => false,
                ],
                franchiseId: (int) $locked->franchise_company_id,
                establishmentId: (int) $locked->establishment_id,
                actorId: $actorId > 0 ? $actorId : null,
            );

            return [
                'sell' => $sell,
                'purchase' => $purchase,
                'parties' => $partyPayload,
                'created' => true,
            ];
        });
    }

    public function hasCompleteBillingLink(FranchiseSupplyOrder $order): bool
    {
        if (! $order->hasBillingLink()) {
            return false;
        }

        if (! $this->hasPurchaseBillingColumns()) {
            return true;
        }

        return $order->billing_purchase_document_id !== null && $order->billing_purchase_document_type !== null;
    }

    /**
     * @return list<array{sell_product_id:int, purchase_product_id:int, unit_id:int, qty:float, unit_price:float, line_total:float}>
     */
    private function buildLinePayloads(FranchiseSupplyOrder $order, string $moment): array
    {
        $out = [];
        foreach ($order->lines as $line) {
            /** @var FranchiseSupplyOrderLine $line */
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
            $resolved = $this->units->resolveForProduct(
                $sellProductId,
                $line->unit_id,
                allowMissing: false,
            );

            $settings = FranchiseSupplySettings::for((int) $order->franchise_company_id);
            $product = Product::query()->find($sellProductId);
            $priced = FranchiseSupplyPricing::resolveUnitPrice(
                $line->unit_cost,
                $product?->price,
                $product?->cost,
                (bool) $settings['supply_copy_supplier_cost'],
            );
            $unitPrice = (float) $priced['unit_price'];
            $lineTotal = FranchiseSupplyPricing::lineTotal($qty, $unitPrice);

            $out[] = [
                'sell_product_id' => $sellProductId,
                'purchase_product_id' => $purchaseProductId,
                'unit_id' => (int) $resolved['unit_id'],
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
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
     * @param  list<array{line_total:float}>  $lines
     * @return array{total_before_tax:float, tax_amount:float, final_total:float}
     */
    private function sumTotals(array $lines): array
    {
        $total = 0.0;
        foreach ($lines as $line) {
            $total += (float) $line['line_total'];
        }
        $total = round($total, 4);

        return [
            'total_before_tax' => $total,
            'tax_amount' => 0.0,
            'final_total' => $total,
        ];
    }

    /**
     * @param  list<array{sell_product_id:int, unit_id:int, qty:float, unit_price:float, line_total:float}>  $lines
     * @param  array{total_before_tax:float, tax_amount:float, final_total:float}  $totals
     */
    private function createDraftSell(
        int $customerContactId,
        int $establishmentId,
        array $lines,
        array $totals,
        int $actorId,
        string $note,
        string $notice,
    ): Transaction {
        $ref = SalesUtile::generateReferenceNumber('sell');
        $txn = Transaction::create([
            'type' => 'sell',
            'status' => 'draft',
            'purpose' => TransactionPurpose::FRANCHISE_SUPPLY,
            'payment_status' => 'due',
            'contact_id' => $customerContactId,
            'establishment_id' => $establishmentId,
            'transaction_date' => now()->toDateString(),
            'due_date' => now()->toDateString(),
            'total_before_tax' => $totals['total_before_tax'],
            'tax_amount' => $totals['tax_amount'],
            'final_total' => $totals['final_total'],
            'totalAfterDiscount' => $totals['total_before_tax'],
            'discount_amount' => 0,
            'created_by' => $actorId,
            'ref_no' => $ref,
            'description' => $note,
            'notice' => $notice,
        ]);

        foreach ($lines as $line) {
            TransactionSellLine::create([
                'transaction_id' => $txn->id,
                'product_id' => $line['sell_product_id'],
                'qyt' => $line['qty'],
                'unit_id' => $line['unit_id'],
                'unit_price_before_discount' => $line['unit_price'],
                'unit_price' => $line['unit_price'],
                'unit_price_inc_tax' => $line['unit_price'],
                'discount_amount' => 0,
                'tax_value' => 0,
                'total_before_vat' => $line['line_total'],
            ]);
        }

        return $txn;
    }

    /**
     * @param  list<array{purchase_product_id:int, unit_id:int, qty:float, unit_price:float, line_total:float}>  $lines
     * @param  array{total_before_tax:float, tax_amount:float, final_total:float}  $totals
     */
    private function createDraftPurchase(
        int $supplierContactId,
        int $establishmentId,
        array $lines,
        array $totals,
        int $actorId,
        string $note,
        string $notice,
    ): Transaction {
        $ref = SalesUtile::generateReferenceNumber('purchases');
        $txn = Transaction::create([
            'type' => 'purchases',
            'status' => 'draft',
            'purpose' => TransactionPurpose::FRANCHISE_SUPPLY,
            'payment_status' => 'due',
            'contact_id' => $supplierContactId,
            'establishment_id' => $establishmentId,
            'transaction_date' => now()->toDateString(),
            'due_date' => now()->toDateString(),
            'total_before_tax' => $totals['total_before_tax'],
            'tax_amount' => $totals['tax_amount'],
            'final_total' => $totals['final_total'],
            'totalAfterDiscount' => $totals['total_before_tax'],
            'discount_amount' => 0,
            'created_by' => $actorId,
            'ref_no' => $ref,
            'description' => $note,
            'notice' => $notice,
        ]);

        foreach ($lines as $line) {
            TransactionePurchasesLine::create([
                'transaction_id' => $txn->id,
                'product_id' => $line['purchase_product_id'],
                'qyt' => $line['qty'],
                'unit_id' => $line['unit_id'],
                'unit_price_before_discount' => $line['unit_price'],
                'unit_price' => $line['unit_price'],
                'unit_price_inc_tax' => $line['unit_price'],
                'discount_amount' => 0,
                'tax_value' => 0,
                'total_before_vat' => $line['line_total'],
            ]);
        }

        return $txn;
    }

    private function resolveGrantorEstablishmentId(): int
    {
        $query = Establishment::query()->withoutGlobalScopes();
        if (method_exists($query->getModel(), 'scopeActive')) {
            // keep soft filters minimal
        }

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
