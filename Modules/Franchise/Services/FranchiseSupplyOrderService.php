<?php

namespace Modules\Franchise\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Accounting\Support\AccountingPermissions;
use Modules\ClientsAndSuppliers\Models\Contact;
use Modules\Establishment\Models\Establishment;
use Modules\Employee\Models\Employee;
use Modules\Franchise\Models\FranchiseAuditLog;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Models\FranchiseReferenceLink;
use Modules\Franchise\Models\FranchiseSupplyOrder;
use Modules\Franchise\Models\FranchiseSupplyOrderLine;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchiseReferenceTypes;
use Modules\Franchise\Support\FranchiseSupplyPricing;
use Modules\Franchise\Support\FranchiseSupplySettings;
use Modules\Franchise\Support\FranchiseSupplyStatuses;
use Modules\General\Models\Transaction;
use Modules\General\Utils\TransactionUtils;
use Modules\Product\Models\Product;
use Modules\Purchases\Support\PurchasesAccess;
use Modules\Purchases\Support\PurchasesPermissions;
use Modules\Sales\Support\SalesAccess;
use Modules\Sales\Support\SalesPermissions;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Isolated franchise supply cycle. Posts final paired sell+purchase invoices
 * through FranchiseSupplyBillingDraftService using the normal journal/inventory paths.
 */
final class FranchiseSupplyOrderService
{
    public function __construct(
        private readonly FranchiseAuditLogger $audit,
        private readonly FranchiseIdentityLinker $identity,
        private readonly FranchisePartyGuard $partyGuard,
        private readonly FranchiseSupplyUnitResolver $unitResolver,
        private readonly FranchiseSupplyBillingDraftService $billingDrafts,
    ) {}

    /**
     * @param  array{
     *   franchise_company_id:int,
     *   establishment_id:int,
     *   notes?:string|null,
     *   lines: list<array{product_id:int, unit_id?:int|null, requested_qty:float|int|string, unit_cost?:float|null}>
     * }  $payload
     */
    public function createDraft(array $payload, ?object $actor = null): FranchiseSupplyOrder
    {
        $actor = $actor ?? auth()->user();
        $companyId = (int) $payload['franchise_company_id'];
        $establishmentId = (int) $payload['establishment_id'];

        $this->assertCanAccessCompany($companyId, $actor);
        $this->assertEstablishmentBelongsToCompany($establishmentId, $companyId, $actor);

        $company = FranchiseCompanies::findOrFail($companyId);
        if (! $company->customer_contact_id || ! $company->supplier_contact_id) {
            $this->identity->ensureLinked($company);
            $company->refresh();
        }

        return DB::transaction(function () use ($payload, $company, $establishmentId, $actor) {
            $order = FranchiseSupplyOrder::create([
                'reference_no' => $this->nextReferenceNo(),
                'franchise_company_id' => $company->id,
                'establishment_id' => $establishmentId,
                'customer_contact_id' => $company->customer_contact_id,
                'supplier_contact_id' => $company->supplier_contact_id,
                'status' => FranchiseSupplyStatuses::DRAFT,
                'notes' => $payload['notes'] ?? null,
                'created_by' => $actor->id ?? null,
                'billing_status' => 'none',
                'franchisee_cash_account_id' => $payload['franchisee_cash_account_id'] ?? null,
                'franchisee_due_account_id' => $payload['franchisee_due_account_id'] ?? null,
            ]);

            // Fail early if identities are inconsistent — before any lines/billing.
            $this->partyGuard->assertSupplyParties($order, $company);

            $this->replaceLines($order, $payload['lines'] ?? [], $company->id, preserveApproved: false);

            $this->audit->record(
                entityType: 'franchise_supply_orders',
                event: FranchiseAuditEvents::CREATED,
                entityId: $order->id,
                newValues: $this->orderSnapshot($order->fresh('lines')),
                franchiseId: (int) $company->id,
                establishmentId: $establishmentId,
                actorId: $actor->id ?? null,
            );

            return $order->fresh('lines');
        });
    }

    /**
     * @param  list<array{product_id:int, unit_id?:int|null, requested_qty:float|int|string}>  $lines
     */
    public function updateDraft(FranchiseSupplyOrder $order, array $payload, ?object $actor = null): FranchiseSupplyOrder
    {
        $actor = $actor ?? auth()->user();
        $this->assertCanAccessOrder($order, $actor);
        $this->assertStatus($order, [FranchiseSupplyStatuses::DRAFT]);

        $before = $this->orderSnapshot($order->load('lines'));

        return DB::transaction(function () use ($order, $payload, $actor, $before) {
            if (isset($payload['establishment_id'])) {
                $estId = (int) $payload['establishment_id'];
                $this->assertEstablishmentBelongsToCompany($estId, (int) $order->franchise_company_id, $actor);
                $order->establishment_id = $estId;
            }
            if (array_key_exists('notes', $payload)) {
                $order->notes = $payload['notes'];
            }
            if (array_key_exists('franchisee_cash_account_id', $payload)) {
                $order->franchisee_cash_account_id = $payload['franchisee_cash_account_id'];
            }
            if (array_key_exists('franchisee_due_account_id', $payload)) {
                $order->franchisee_due_account_id = $payload['franchisee_due_account_id'];
            }
            $order->save();

            if (isset($payload['lines'])) {
                $this->replaceLines($order, $payload['lines'], (int) $order->franchise_company_id, preserveApproved: false);
            }

            $fresh = $order->fresh('lines');
            [$old, $new] = FranchiseAuditLogger::changedOnly($before, $this->orderSnapshot($fresh));
            if ($old !== []) {
                $this->audit->record(
                    entityType: 'franchise_supply_orders',
                    event: FranchiseAuditEvents::UPDATED,
                    entityId: $order->id,
                    oldValues: $old,
                    newValues: $new,
                    franchiseId: (int) $order->franchise_company_id,
                    establishmentId: (int) $order->establishment_id,
                );
            }

            return $fresh;
        });
    }

    public function submit(FranchiseSupplyOrder $order, ?object $actor = null): FranchiseSupplyOrder
    {
        $actor = $actor ?? auth()->user();
        $this->assertCanAccessOrder($order, $actor);
        $this->assertStatus($order, [FranchiseSupplyStatuses::DRAFT]);
        if ($order->lines()->count() === 0) {
            throw ValidationException::withMessages(['lines' => __('franchise::lang.supply_lines_required')]);
        }

        return $this->transition($order, FranchiseSupplyStatuses::SUBMITTED, $actor, function (FranchiseSupplyOrder $o) {
            $o->submitted_at = now();
        });
    }

    /**
     * @param  list<array{line_id:int, approved_qty:float|int|string, reason?:string|null}>  $approvals
     * @param  array{invoice_type?:string, grantor_collection_account_id?:int|null, paid_amount?:float|int|string, payment_on?:string|null}  $billing
     */
    public function approve(FranchiseSupplyOrder $order, array $approvals, ?object $actor = null, array $billing = []): FranchiseSupplyOrder
    {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $this->assertCanAccessOrder($order, $actor);
        $this->assertStatus($order, [FranchiseSupplyStatuses::SUBMITTED]);

        // New supply billing is always credit on party current accounts.
        $order->invoice_type = 'due';
        $order->grantor_collection_account_id = null;
        $order->grantor_paid_amount = 0;
        $order->grantor_paid_on = null;
        $order->franchisee_purchase_account_id = null;
        $order->save();
        $this->billingDrafts->assertReadyToPost($order);

        $settings = FranchiseSupplySettings::for((int) $order->franchise_company_id);
        $before = $this->orderSnapshot($order->load('lines'));
        $fromStatus = $before['status'] ?? $order->status;

        $fresh = DB::transaction(function () use ($order, $approvals, $actor, $settings, $before, $billing) {
            $lines = $order->lines()->get()->keyBy('id');
            $partial = false;

            foreach ($approvals as $row) {
                $line = $lines->get((int) $row['line_id']);
                if (! $line) {
                    throw ValidationException::withMessages(['approvals' => __('franchise::lang.supply_line_not_found')]);
                }
                $approvedQty = round((float) $row['approved_qty'], 4);
                if ($approvedQty < 0) {
                    throw ValidationException::withMessages(['approved_qty' => __('franchise::lang.supply_qty_invalid')]);
                }

                $requested = (float) $line->requested_qty;
                if (abs($approvedQty - $requested) > 0.0001) {
                    if (! $settings['supply_allow_direct_approval_adjustment']) {
                        throw new HttpException(422, __('franchise::lang.supply_approval_adjustment_disabled'));
                    }
                    $reason = trim((string) ($row['reason'] ?? ''));
                    if ($reason === '') {
                        throw ValidationException::withMessages(['reason' => __('franchise::lang.supply_adjustment_reason_required')]);
                    }
                    $line->approval_adjustment_reason = $reason;
                    $partial = true;
                }
                if ($approvedQty < $requested - 0.0001) {
                    $partial = true;
                }

                $line->approved_qty = $approvedQty;
                $line->save();
            }

            // Lines not in payload keep approved_qty = requested (full accept)
            foreach ($lines as $line) {
                if ($line->approved_qty === null) {
                    $line->approved_qty = (float) $line->requested_qty;
                    $line->save();
                }
            }

            $status = $partial
                ? FranchiseSupplyStatuses::PARTIALLY_APPROVED
                : FranchiseSupplyStatuses::APPROVED;

            $order->status = $status;
            $order->approved_at = now();
            $order->approved_by = $actor->id ?? null;
            $order->save();

            $this->maybeMarkBillingDraft($order, 'approval');
            if ($order->billing_status === 'draft_pending') {
                $this->billingDrafts->ensurePostedDocuments($order, 'approval', $actor, $billing);
            }

            $fresh = $order->fresh('lines');
            $this->audit->record(
                entityType: 'franchise_supply_orders',
                event: FranchiseAuditEvents::STATUS_CHANGED,
                entityId: $order->id,
                oldValues: $before,
                newValues: $this->orderSnapshot($fresh),
                franchiseId: (int) $order->franchise_company_id,
                establishmentId: (int) $order->establishment_id,
                actorId: $actor->id ?? null,
            );

            return $fresh;
        });

        $this->syncBillingDraftsOutsideTransaction($fresh, 'approval', $actor);
        if ((string) $fresh->billing_status === 'posted') {
            $this->billingDrafts->queueZatcaForOrder($fresh);
        }
        FranchiseSupplyNotifier::notifyStatusChanged($fresh, $fromStatus, $fresh->status);

        return $fresh->fresh('lines');
    }

    public function markPreparing(FranchiseSupplyOrder $order, ?object $actor = null): FranchiseSupplyOrder
    {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $this->assertCanAccessOrder($order, $actor);

        return $this->transition($order, FranchiseSupplyStatuses::PREPARING, $actor);
    }

    /**
     * @param  list<array{line_id:int, shipped_qty:float|int|string}>  $shipments
     * @param  array{ship_reference?:string|null, ship_notes?:string|null, stock_ref_type?:string|null, stock_ref_id?:int|null}  $meta
     */
    public function ship(FranchiseSupplyOrder $order, array $shipments, array $meta = [], ?object $actor = null): FranchiseSupplyOrder
    {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $this->assertCanAccessOrder($order, $actor);
        $this->assertStatus($order, [
            FranchiseSupplyStatuses::APPROVED,
            FranchiseSupplyStatuses::PARTIALLY_APPROVED,
            FranchiseSupplyStatuses::PREPARING,
        ]);

        $before = $this->orderSnapshot($order->load('lines'));
        $fromStatus = $before['status'] ?? $order->status;

        $fresh = DB::transaction(function () use ($order, $shipments, $meta, $actor, $before) {
            $lines = $order->lines()->get()->keyBy('id');

            foreach ($shipments as $row) {
                $line = $lines->get((int) $row['line_id']);
                if (! $line) {
                    throw ValidationException::withMessages(['shipments' => __('franchise::lang.supply_line_not_found')]);
                }
                $shipped = round((float) $row['shipped_qty'], 4);
                if ($shipped < 0) {
                    throw ValidationException::withMessages(['shipped_qty' => __('franchise::lang.supply_qty_invalid')]);
                }
                $cap = (float) ($line->approved_qty ?? $line->requested_qty);
                if ($shipped > $cap + 0.0001) {
                    throw ValidationException::withMessages([
                        'shipped_qty' => __('franchise::lang.supply_ship_exceeds_approved'),
                    ]);
                }
                $line->shipped_qty = $shipped;
                $line->refreshDiscrepancy();
                $line->save();
            }

            if (! empty($meta['stock_ref_type']) && ! empty($meta['stock_ref_id'])) {
                // Explicit link only — does not create inventory movements (avoids double deduct).
                $order->grantor_stock_ref_type = (string) $meta['stock_ref_type'];
                $order->grantor_stock_ref_id = (int) $meta['stock_ref_id'];
                $order->grantor_stock_linked_at = now();
            }

            $order->ship_reference = $meta['ship_reference'] ?? $order->ship_reference;
            $order->ship_notes = $meta['ship_notes'] ?? $order->ship_notes;
            $order->status = FranchiseSupplyStatuses::SHIPPED;
            $order->shipped_at = now();
            $order->shipped_by = $actor->id ?? null;
            $order->save();

            $this->maybeMarkBillingDraft($order, 'shipment');

            $fresh = $order->fresh('lines');
            $this->audit->record(
                entityType: 'franchise_supply_orders',
                event: FranchiseAuditEvents::STATUS_CHANGED,
                entityId: $order->id,
                oldValues: $before,
                newValues: $this->orderSnapshot($fresh),
                franchiseId: (int) $order->franchise_company_id,
                establishmentId: (int) $order->establishment_id,
                actorId: $actor->id ?? null,
            );

            return $fresh;
        });

        $this->syncBillingDraftsOutsideTransaction($fresh, 'shipment', $actor);
        FranchiseSupplyNotifier::notifyStatusChanged($fresh, $fromStatus, $fresh->status);

        return $fresh->fresh('lines');
    }

    /**
     * @param  list<array{line_id:int, received_qty:float|int|string, force_overage?:bool, overage_reason?:string|null}>  $receipts
     */
    public function receive(FranchiseSupplyOrder $order, array $receipts, ?object $actor = null): FranchiseSupplyOrder
    {
        $actor = $actor ?? auth()->user();
        $this->assertCanAccessOrder($order, $actor);
        $this->assertStatus($order, [
            FranchiseSupplyStatuses::SHIPPED,
            FranchiseSupplyStatuses::PARTIALLY_RECEIVED,
        ]);

        // Franchisee receives; grantor may assist.
        if (FranchiseDataAccess::isFranchisee($actor)) {
            FranchiseDataAccess::assertCanAccessEstablishment((int) $order->establishment_id, $actor);
        }

        $before = $this->orderSnapshot($order->load('lines'));
        $fromStatus = $before['status'] ?? $order->status;

        $fresh = DB::transaction(function () use ($order, $receipts, $actor, $before) {
            $lines = $order->lines()->get()->keyBy('id');

            foreach ($receipts as $row) {
                $line = $lines->get((int) $row['line_id']);
                if (! $line) {
                    throw ValidationException::withMessages(['receipts' => __('franchise::lang.supply_line_not_found')]);
                }
                $received = round((float) $row['received_qty'], 4);
                if ($received < 0) {
                    throw ValidationException::withMessages(['received_qty' => __('franchise::lang.supply_qty_invalid')]);
                }

                $shipped = (float) $line->shipped_qty;
                if ($received > $shipped + 0.0001) {
                    $force = (bool) ($row['force_overage'] ?? false);
                    $reason = trim((string) ($row['overage_reason'] ?? ''));
                    if (! $force || $reason === '' || ! $this->canForceReceiveOverage($actor)) {
                        throw new HttpException(422, __('franchise::lang.supply_receive_exceeds_shipped'));
                    }
                    $line->receive_overage_exception = true;
                    $line->receive_overage_reason = $reason;
                }

                $line->received_qty = $received;
                $line->refreshDiscrepancy();
                $line->save();
            }

            $allLines = $order->lines()->get();
            $hasShipped = $allLines->sum(fn ($l) => (float) $l->shipped_qty) > 0;
            $fully = $hasShipped && $allLines->every(
                fn (FranchiseSupplyOrderLine $l) => (float) $l->received_qty + 0.0001 >= (float) $l->shipped_qty
            );

            $order->status = $fully
                ? FranchiseSupplyStatuses::RECEIVED
                : FranchiseSupplyStatuses::PARTIALLY_RECEIVED;
            $order->received_at = now();
            $order->received_by = $actor->id ?? null;
            $order->discrepancy_summary = $this->buildDiscrepancySummary($allLines);
            $order->save();

            $this->maybeMarkBillingDraft($order, 'receipt');

            $settings = FranchiseSupplySettings::for((int) $order->franchise_company_id);
            if ($fully && $settings['supply_auto_close_discrepancy'] === true) {
                // Still require zero discrepancy — never silent-close with gaps.
                $hasGap = $allLines->contains(fn ($l) => abs((float) $l->discrepancy_qty) > 0.0001);
                if (! $hasGap) {
                    $order->status = FranchiseSupplyStatuses::CLOSED;
                    $order->closed_at = now();
                    $order->closed_by = $actor->id ?? null;
                    $order->save();
                }
            }

            $fresh = $order->fresh('lines');
            $this->audit->record(
                entityType: 'franchise_supply_orders',
                event: FranchiseAuditEvents::STATUS_CHANGED,
                entityId: $order->id,
                oldValues: $before,
                newValues: $this->orderSnapshot($fresh),
                franchiseId: (int) $order->franchise_company_id,
                establishmentId: (int) $order->establishment_id,
                actorId: $actor->id ?? null,
            );

            return $fresh;
        });

        $this->syncBillingDraftsOutsideTransaction($fresh, 'receipt', $actor);
        FranchiseSupplyNotifier::notifyStatusChanged($fresh, $fromStatus, $fresh->status);

        return $fresh->fresh('lines');
    }

    public function close(FranchiseSupplyOrder $order, ?object $actor = null): FranchiseSupplyOrder
    {
        $actor = $actor ?? auth()->user();
        $this->assertGrantor($actor);
        $this->assertCanAccessOrder($order, $actor);
        $this->assertStatus($order, [
            FranchiseSupplyStatuses::RECEIVED,
            FranchiseSupplyStatuses::PARTIALLY_RECEIVED,
        ]);

        $settings = FranchiseSupplySettings::for((int) $order->franchise_company_id);
        $order->load('lines');
        $summary = $this->buildDiscrepancySummary($order->lines);
        $order->discrepancy_summary = $summary;

        $hasGap = collect($summary['lines'] ?? [])->contains(fn ($l) => abs((float) ($l['discrepancy_qty'] ?? 0)) > 0.0001);
        if ($hasGap && ! $settings['supply_auto_close_discrepancy']) {
            // Closing with discrepancy is allowed only as explicit reconcile (grantor), recorded in audit — not silent.
            // We still allow close but require the action (explicit). Auto is false so we don't auto; manual close OK with audit.
        }

        return $this->transition($order, FranchiseSupplyStatuses::CLOSED, $actor, function (FranchiseSupplyOrder $o) use ($actor, $summary) {
            $o->closed_at = now();
            $o->closed_by = $actor->id ?? null;
            $o->discrepancy_summary = $summary;
        });
    }

    public function cancel(FranchiseSupplyOrder $order, ?string $reason = null, ?object $actor = null): FranchiseSupplyOrder
    {
        $actor = $actor ?? auth()->user();
        $this->assertCanAccessOrder($order, $actor);

        if (! in_array($order->status, FranchiseSupplyStatuses::cancellable(), true)) {
            throw new HttpException(422, __('franchise::lang.supply_cannot_cancel'));
        }

        if ($order->hasStockLink() || $order->hasBillingLink()) {
            throw new HttpException(422, __('franchise::lang.supply_cannot_cancel_linked'));
        }

        return $this->transition($order, FranchiseSupplyStatuses::CANCELLED, $actor, function (FranchiseSupplyOrder $o) use ($actor, $reason) {
            $o->cancelled_at = now();
            $o->cancelled_by = $actor->id ?? null;
            $o->cancel_reason = $reason;
        });
    }

    /**
     * Soft-delete is forbidden after stock/billing; use cancel/reverse instead.
     */
    public function assertDeletable(FranchiseSupplyOrder $order): void
    {
        if ($order->hasStockLink() || $order->hasBillingLink()
            || in_array($order->status, [
                FranchiseSupplyStatuses::SHIPPED,
                FranchiseSupplyStatuses::PARTIALLY_RECEIVED,
                FranchiseSupplyStatuses::RECEIVED,
                FranchiseSupplyStatuses::CLOSED,
            ], true)) {
            throw new HttpException(422, __('franchise::lang.supply_delete_forbidden'));
        }
    }

    /**
     * @param  list<FranchiseSupplyOrderLine>|\Illuminate\Support\Collection  $lines
     * @return array{has_discrepancy:bool, lines: list<array<string, mixed>>}
     */
    public function buildDiscrepancySummary($lines): array
    {
        $rows = [];
        $has = false;
        foreach ($lines as $line) {
            $disc = round((float) $line->shipped_qty - (float) $line->received_qty, 4);
            if (abs($disc) > 0.0001) {
                $has = true;
            }
            $rows[] = [
                'line_id' => $line->id,
                'product_id' => $line->product_id,
                'requested_qty' => (float) $line->requested_qty,
                'approved_qty' => $line->approved_qty !== null ? (float) $line->approved_qty : null,
                'shipped_qty' => (float) $line->shipped_qty,
                'received_qty' => (float) $line->received_qty,
                'discrepancy_qty' => $disc,
            ];
        }

        return ['has_discrepancy' => $has, 'lines' => $rows];
    }

    private function transition(
        FranchiseSupplyOrder $order,
        string $to,
        ?object $actor,
        ?callable $mutator = null,
    ): FranchiseSupplyOrder {
        if (! FranchiseSupplyStatuses::canTransition($order->status, $to)) {
            throw new HttpException(422, __('franchise::lang.supply_invalid_transition', [
                'from' => $order->status,
                'to' => $to,
            ]));
        }

        $before = $this->orderSnapshot($order->loadMissing('lines'));
        $fromStatus = $before['status'] ?? $order->status;

        $fresh = DB::transaction(function () use ($order, $to, $actor, $mutator, $before) {
            $order->status = $to;
            if ($mutator) {
                $mutator($order);
            }
            $order->save();

            $fresh = $order->fresh('lines');
            $this->audit->record(
                entityType: 'franchise_supply_orders',
                event: FranchiseAuditEvents::STATUS_CHANGED,
                entityId: $order->id,
                oldValues: ['status' => $before['status'] ?? null, 'snapshot' => $before],
                newValues: ['status' => $to, 'snapshot' => $this->orderSnapshot($fresh)],
                franchiseId: (int) $order->franchise_company_id,
                establishmentId: (int) $order->establishment_id,
                actorId: $actor->id ?? null,
            );

            return $fresh;
        });

        FranchiseSupplyNotifier::notifyStatusChanged($fresh, $fromStatus, $to);

        return $fresh;
    }

    /**
     * Timeline for the order details drawer (created + status changes).
     *
     * @return list<array{
     *   id:int,
     *   event:string,
     *   from_status:?string,
     *   to_status:?string,
     *   from_label:string,
     *   to_label:string,
     *   actor_id:?int,
     *   actor_name:string,
     *   at:string,
     *   at_human:string
     * }>
     */
    public function statusHistory(FranchiseSupplyOrder $order): array
    {
        $logs = FranchiseAuditLog::query()
            ->where('entity_type', 'franchise_supply_orders')
            ->where('entity_id', (int) $order->id)
            ->whereIn('event', [
                FranchiseAuditEvents::CREATED,
                FranchiseAuditEvents::STATUS_CHANGED,
            ])
            ->orderByDesc('id')
            ->get();

        $actorIds = $logs->pluck('actor_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $actors = $actorIds === []
            ? collect()
            : Employee::query()->whereIn('id', $actorIds)->get(['id', 'name', 'name_en'])->keyBy('id');

        $localeAr = app()->getLocale() === 'ar';

        return $logs->map(function (FranchiseAuditLog $log) use ($actors, $localeAr) {
            [$from, $to] = $this->extractStatusPair($log);
            if ($log->event === FranchiseAuditEvents::CREATED && ($to === null || $to === '')) {
                $to = FranchiseSupplyStatuses::DRAFT;
            }

            $actor = $log->actor_id ? $actors->get((int) $log->actor_id) : null;
            $actorName = $actor
                ? (string) ($localeAr ? ($actor->name ?: $actor->name_en) : ($actor->name_en ?: $actor->name))
                : __('franchise::lang.supply_history_system');

            $at = $log->created_at;

            return [
                'id' => (int) $log->id,
                'event' => (string) $log->event,
                'from_status' => $from,
                'to_status' => $to,
                'from_label' => FranchiseSupplyNotifier::statusLabel($from),
                'to_label' => FranchiseSupplyNotifier::statusLabel($to),
                'actor_id' => $log->actor_id ? (int) $log->actor_id : null,
                'actor_name' => $actorName !== '' ? $actorName : __('franchise::lang.supply_history_unknown_actor'),
                'at' => $at ? $at->toDateTimeString() : '',
                'at_human' => $at ? $at->diffForHumans() : '',
            ];
        })->values()->all();
    }

    /**
     * @return array{0:?string,1:?string}
     */
    private function extractStatusPair(FranchiseAuditLog $log): array
    {
        $old = is_array($log->old_values) ? $log->old_values : [];
        $new = is_array($log->new_values) ? $log->new_values : [];

        $from = $old['status'] ?? ($old['snapshot']['status'] ?? null);
        $to = $new['status'] ?? ($new['snapshot']['status'] ?? null);

        return [
            $from !== null ? (string) $from : null,
            $to !== null ? (string) $to : null,
        ];
    }

    /**
     * @param  list<array{product_id:int, unit_id?:int|null, requested_qty:float|int|string, unit_cost?:float|null}>  $lines
     */
    private function replaceLines(
        FranchiseSupplyOrder $order,
        array $lines,
        int $franchiseCompanyId,
        bool $preserveApproved,
    ): void {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('franchise::lang.supply_lines_required')]);
        }

        $settings = FranchiseSupplySettings::for($franchiseCompanyId);
        $order->lines()->delete();

        $sort = 0;
        foreach ($lines as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            $qty = round((float) ($row['requested_qty'] ?? 0), 4);
            if ($productId <= 0 || $qty <= 0) {
                throw ValidationException::withMessages(['lines' => __('franchise::lang.supply_qty_invalid')]);
            }

            $product = Product::query()->findOrFail($productId);
            $refLink = FranchiseReferenceLink::query()
                ->where('franchise_id', $franchiseCompanyId)
                ->where('link_type', FranchiseReferenceTypes::PRODUCT)
                ->where(function ($q) use ($productId) {
                    $q->where('source_id', $productId)->orWhere('target_id', $productId);
                })
                ->first();

            $explicitCost = array_key_exists('unit_cost', $row) ? $row['unit_cost'] : null;
            $priced = FranchiseSupplyPricing::resolveForProduct(
                $product,
                $explicitCost,
                (bool) $settings['supply_copy_supplier_cost'],
            );

            $resolvedUnit = $this->unitResolver->resolveForProduct(
                $productId,
                $row['unit_id'] ?? null,
                allowMissing: true,
            );
            $unitId = $resolvedUnit['unit_id'] > 0 ? $resolvedUnit['unit_id'] : null;
            $unitName = $row['unit_name'] ?? ($resolvedUnit['unit_name'] !== '' ? $resolvedUnit['unit_name'] : null);
            $taxRate = isset($row['tax_rate']) ? (float) $row['tax_rate'] : 0.0;
            $inclusive = (bool) ($row['tax_inclusive'] ?? false);
            $taxed = FranchiseSupplyPricing::lineTaxBreakdown($qty, $priced['unit_price'], $taxRate, $inclusive);

            FranchiseSupplyOrderLine::create([
                'supply_order_id' => $order->id,
                'product_id' => $productId,
                'unit_id' => $unitId,
                'reference_link_id' => $refLink?->id,
                'product_name_snapshot' => $product->name_ar ?? $product->name_en ?? (string) $productId,
                'unit_name_snapshot' => $unitName,
                'requested_qty' => $qty,
                'approved_qty' => $preserveApproved ? ($row['approved_qty'] ?? null) : null,
                'shipped_qty' => 0,
                'received_qty' => 0,
                'discrepancy_qty' => 0,
                'sort_order' => $sort++,
                // Stored transfer unit price (column name historical: unit_cost).
                'unit_cost' => $priced['unit_price'],
                'tax_rate' => $taxRate,
                'tax_inclusive' => $inclusive,
                'vat_value' => $taxed['vat'],
                'total_before_vat' => $taxed['net'],
                'total_after_vat' => $taxed['gross'],
            ]);
        }
    }

    private function maybeMarkBillingDraft(FranchiseSupplyOrder $order, string $moment): void
    {
        $settings = FranchiseSupplySettings::for((int) $order->franchise_company_id);
        $trigger = $settings['supply_billing_trigger'];

        $should = match ($trigger) {
            FranchiseSupplySettings::BILLING_ON_SHIPMENT => $moment === 'shipment',
            FranchiseSupplySettings::BILLING_ON_RECEIPT => $moment === 'receipt',
            default => in_array($moment, ['approval', 'receipt'], true), // draft marker only
        };

        if ($should && in_array((string) $order->billing_status, ['none', 'draft_pending'], true)) {
            $order->billing_status = 'draft_pending';
            $order->save();
        }
    }

    /**
     * After supply status commits: post final sell+purchase when billing is pending.
     * Failures are audited and do not roll back the supply status transition.
     */
    private function syncBillingDraftsOutsideTransaction(
        FranchiseSupplyOrder $order,
        string $moment,
        ?object $actor,
    ): void {
        $order->refresh();
        if (! in_array((string) $order->billing_status, ['draft_pending'], true)) {
            return;
        }
        if ($this->billingDrafts->hasCompleteBillingLink($order)) {
            $sell = \Modules\General\Models\Transaction::query()->find((int) $order->billing_document_id);
            if ($sell && \Modules\General\Models\Transaction::isFinalizedStatus($sell->status)) {
                return;
            }
        }

        try {
            $this->billingDrafts->ensurePostedDocuments($order, $moment, $actor);
            $this->billingDrafts->queueZatcaForOrder($order->fresh());
        } catch (\Throwable $e) {
            $this->audit->record(
                entityType: 'franchise_supply_orders',
                event: FranchiseAuditEvents::BILLING_BLOCKED,
                entityId: (int) $order->id,
                newValues: [
                    'moment' => $moment,
                    'billing_status' => $order->billing_status,
                    'error' => $e->getMessage(),
                ],
                franchiseId: (int) $order->franchise_company_id,
                establishmentId: (int) $order->establishment_id,
                actorId: $actor->id ?? null,
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function partiesPayload(FranchiseSupplyOrder $order): array
    {
        return $this->partyGuard->describe($order);
    }

    /**
     * @return array<string, mixed>
     */
    public function billingPayload(FranchiseSupplyOrder $order): array
    {
        return [
            'billing_status' => $order->billing_status,
            'has_billing_link' => $order->hasBillingLink(),
            'has_purchase_billing_link' => $order->hasPurchaseBillingLink(),
            'sell_document' => [
                'type' => $order->billing_document_type,
                'id' => $order->billing_document_id,
                'role' => 'grantor_sales_invoice',
                'contact_role' => 'franchisee_as_customer',
            ],
            'purchase_document' => [
                'type' => $order->billing_purchase_document_type ?? null,
                'id' => $order->billing_purchase_document_id ?? null,
                'role' => 'franchisee_purchase_invoice',
                'contact_role' => 'grantor_as_supplier',
            ],
            'invoice_notice' => __('franchise::lang.supply_billing_invoice_notice', [
                'ref' => $order->reference_no,
            ]),
            'invoice_note' => __('franchise::lang.supply_billing_invoice_note', [
                'ref' => $order->reference_no,
                'moment' => __('franchise::lang.supply_billing_moment_'.$this->guessBillingMoment($order)),
            ]),
            'invoice_type' => $order->billing_status === 'posted' ? ($order->invoice_type ?: 'due') : 'due',
            'grantor_collection_account_id' => $order->grantor_collection_account_id,
            'franchisee_purchase_account_id' => $order->franchisee_purchase_account_id,
            'franchisee_cash_account_id' => $order->franchisee_cash_account_id ?? null,
            'franchisee_due_account_id' => $order->franchisee_due_account_id ?? null,
            'grantor_paid_amount' => $order->grantor_paid_amount ?? null,
            'journals_auto_posted' => $order->billing_status === 'posted',
            'payments_auto_created' => false,
            'credit_on_current_accounts' => true,
            'excluded_from_franchise_fees' => true,
            'settlement' => $this->settlementPayload($order),
        ];
    }

    /**
     * Settlement options after invoices are posted.
     * Customer/supplier receipts allocate invoices; accounting vouchers post to party GLs.
     *
     * @return array<string, mixed>
     */
    public function settlementPayload(FranchiseSupplyOrder $order): array
    {
        $posted = (string) $order->billing_status === 'posted';
        $isFranchisee = FranchiseDataAccess::isFranchisee();
        $sell = $this->findBillingTransaction((int) ($order->billing_document_id ?? 0));
        $purchase = $this->findBillingTransaction((int) ($order->billing_purchase_document_id ?? 0));
        $sellRemaining = $this->invoiceRemaining($sell);
        $purchaseRemaining = $this->invoiceRemaining($purchase);
        $customer = Contact::query()->find((int) ($order->customer_contact_id ?? 0));
        $supplier = Contact::query()->find((int) ($order->supplier_contact_id ?? 0));
        $note = __('franchise::lang.supply_settlement_note', ['ref' => $order->reference_no]);

        $customerReceiptUrl = null;
        $supplierReceiptUrl = null;
        $receiptVoucherUrl = null;
        $paymentVoucherUrl = null;
        $customerReceiptsIndexUrl = null;
        $supplierReceiptsIndexUrl = null;
        $receiptVouchersIndexUrl = null;
        $paymentVouchersIndexUrl = null;

        if ($posted && $sell && $sellRemaining > 0.009 && Route::has('create-receipts')) {
            $customerReceiptUrl = route('create-receipts', array_filter([
                'client_id' => (int) $order->customer_contact_id,
                'transaction_id' => (int) $sell->id,
                'paid_amount' => $sellRemaining,
                'additional_notes' => $note,
            ], fn ($v) => $v !== null && $v !== ''));
        }
        if ($posted && $purchase && $purchaseRemaining > 0.009 && Route::has('create-suppliers-receipts')) {
            $supplierReceiptUrl = route('create-suppliers-receipts', array_filter([
                'client_id' => (int) $order->supplier_contact_id,
                'transaction_id' => (int) $purchase->id,
                'paid_amount' => $purchaseRemaining,
                'additional_notes' => $note,
            ], fn ($v) => $v !== null && $v !== ''));
        }
        if ($posted && $sellRemaining > 0.009 && (int) ($customer?->account_id ?? 0) > 0 && Route::has('receipt-vouchers')) {
            $receiptVoucherUrl = route('receipt-vouchers', [
                'from_account' => (int) $customer->account_id,
                'paid_amount' => $sellRemaining,
                'notice' => $note,
                'open' => 1,
            ]);
        }
        if ($posted && $purchaseRemaining > 0.009 && (int) ($supplier?->account_id ?? 0) > 0 && Route::has('payment-vouchers')) {
            $paymentVoucherUrl = route('payment-vouchers', [
                'from_account' => (int) $supplier->account_id,
                'paid_amount' => $purchaseRemaining,
                'notice' => $note,
                'open' => 1,
            ]);
        }
        if (Route::has('receipts')) {
            $customerReceiptsIndexUrl = route('receipts');
        }
        if (Route::has('suppliers-receipts')) {
            $supplierReceiptsIndexUrl = route('suppliers-receipts');
        }
        if (Route::has('receipt-vouchers')) {
            $receiptVouchersIndexUrl = route('receipt-vouchers');
        }
        if (Route::has('payment-vouchers')) {
            $paymentVouchersIndexUrl = route('payment-vouchers');
        }

        return [
            'posted' => $posted,
            'is_franchisee' => $isFranchisee,
            'sell_remaining' => $sellRemaining,
            'purchase_remaining' => $purchaseRemaining,
            'sell_payment_status' => $sell?->payment_status,
            'purchase_payment_status' => $purchase?->payment_status,
            'customer_contact_id' => (int) ($order->customer_contact_id ?? 0) ?: null,
            'supplier_contact_id' => (int) ($order->supplier_contact_id ?? 0) ?: null,
            'customer_account_id' => (int) ($customer?->account_id ?? 0) ?: null,
            'supplier_account_id' => (int) ($supplier?->account_id ?? 0) ?: null,
            'can_customer_receipt' => SalesAccess::can(SalesPermissions::RECEIPTS_CREATE),
            'can_supplier_receipt' => PurchasesAccess::can(PurchasesPermissions::VOUCHERS_CREATE),
            'can_receipt_voucher' => AccountingAccess::can(AccountingPermissions::RECEIPT_CREATE),
            'can_payment_voucher' => AccountingAccess::can(AccountingPermissions::PAYMENT_CREATE),
            'can_customer_receipts_index' => SalesAccess::can(SalesPermissions::RECEIPTS_SHOW),
            'can_supplier_receipts_index' => PurchasesAccess::can(PurchasesPermissions::VOUCHERS_SHOW),
            'can_receipt_vouchers_index' => AccountingAccess::can(AccountingPermissions::RECEIPT_SHOW),
            'can_payment_vouchers_index' => AccountingAccess::can(AccountingPermissions::PAYMENT_SHOW),
            'customer_receipt_url' => $customerReceiptUrl,
            'supplier_receipt_url' => $supplierReceiptUrl,
            'receipt_voucher_url' => $receiptVoucherUrl,
            'payment_voucher_url' => $paymentVoucherUrl,
            'customer_receipts_index_url' => $customerReceiptsIndexUrl,
            'supplier_receipts_index_url' => $supplierReceiptsIndexUrl,
            'receipt_vouchers_index_url' => $receiptVouchersIndexUrl,
            'payment_vouchers_index_url' => $paymentVouchersIndexUrl,
            'note' => $note,
        ];
    }

    private function findBillingTransaction(int $id): ?Transaction
    {
        if ($id <= 0) {
            return null;
        }

        return Transaction::query()->withoutGlobalScopes()->find($id);
    }

    private function invoiceRemaining(?Transaction $transaction): float
    {
        if (! $transaction) {
            return 0.0;
        }

        $paid = (new TransactionUtils)->getTotalPaid($transaction->id);

        return max(0.0, round((float) $transaction->final_total - (float) $paid, 2));
    }

    /**
     * Invoice-like financial summary for API / UI (mirrors draft sell+purchase totals).
     *
     * @return array<string, mixed>
     */
    public function financialPayload(FranchiseSupplyOrder $order): array
    {
        $order->loadMissing('lines');

        return FranchiseSupplyPricing::summarizeOrder($order);
    }

    private function guessBillingMoment(FranchiseSupplyOrder $order): string
    {
        return match ($order->status) {
            FranchiseSupplyStatuses::SHIPPED, FranchiseSupplyStatuses::PARTIALLY_RECEIVED => 'shipment',
            FranchiseSupplyStatuses::RECEIVED, FranchiseSupplyStatuses::CLOSED => 'receipt',
            default => 'approval',
        };
    }

    private function nextReferenceNo(): string
    {
        $prefix = 'FSO-'.now()->format('Ymd');
        $last = FranchiseSupplyOrder::query()
            ->where('reference_no', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('reference_no');
        $seq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $seq = (int) $m[1] + 1;
        }

        return sprintf('%s-%04d', $prefix, $seq);
    }

    private function assertStatus(FranchiseSupplyOrder $order, array $allowed): void
    {
        if (! in_array($order->status, $allowed, true)) {
            throw new HttpException(422, __('franchise::lang.supply_invalid_status', [
                'status' => $order->status,
            ]));
        }
    }

    private function assertGrantor(?object $actor): void
    {
        if (FranchiseDataAccess::isFranchisee($actor)) {
            throw new HttpException(403, __('franchise::lang.supply_grantor_only'));
        }
    }

    private function canForceReceiveOverage(?object $actor): bool
    {
        // Exception path: HQ grantor only (never silent for franchisee).
        return ! FranchiseDataAccess::isFranchisee($actor);
    }

    private function assertCanAccessCompany(int $companyId, ?object $actor): void
    {
        if (FranchiseDataAccess::isFranchisee($actor)) {
            if ((int) ($actor->franchise_id ?? 0) !== $companyId) {
                throw new HttpException(403, __('franchise::lang.franchise_establishment_forbidden'));
            }
        }
    }

    private function assertCanAccessOrder(FranchiseSupplyOrder $order, ?object $actor): void
    {
        $this->assertCanAccessCompany((int) $order->franchise_company_id, $actor);
        if (FranchiseDataAccess::isFranchisee($actor)) {
            FranchiseDataAccess::assertCanAccessEstablishment((int) $order->establishment_id, $actor);
        }
    }

    private function assertEstablishmentBelongsToCompany(int $establishmentId, int $companyId, ?object $actor): void
    {
        if (FranchiseDataAccess::isFranchisee($actor)) {
            FranchiseDataAccess::assertCanAccessEstablishment($establishmentId, $actor);
        }

        $est = Establishment::withoutGlobalScope('excludeFranchise')->find($establishmentId);
        if (! $est || (int) $est->franchise_id !== $companyId) {
            throw new HttpException(422, __('franchise::lang.supply_establishment_mismatch'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function orderSnapshot(FranchiseSupplyOrder $order): array
    {
        return [
            'id' => $order->id,
            'reference_no' => $order->reference_no,
            'status' => $order->status,
            'franchise_company_id' => $order->franchise_company_id,
            'establishment_id' => $order->establishment_id,
            'customer_contact_id' => $order->customer_contact_id,
            'supplier_contact_id' => $order->supplier_contact_id,
            'billing_status' => $order->billing_status,
            'billing_document_type' => $order->billing_document_type,
            'billing_document_id' => $order->billing_document_id,
            'billing_purchase_document_type' => $order->billing_purchase_document_type ?? null,
            'billing_purchase_document_id' => $order->billing_purchase_document_id ?? null,
            'grantor_stock_ref_type' => $order->grantor_stock_ref_type,
            'grantor_stock_ref_id' => $order->grantor_stock_ref_id,
            'lines' => $order->relationLoaded('lines')
                ? $order->lines->map(fn (FranchiseSupplyOrderLine $l) => [
                    'id' => $l->id,
                    'product_id' => $l->product_id,
                    'unit_id' => $l->unit_id,
                    'requested_qty' => (float) $l->requested_qty,
                    'approved_qty' => $l->approved_qty !== null ? (float) $l->approved_qty : null,
                    'shipped_qty' => (float) $l->shipped_qty,
                    'received_qty' => (float) $l->received_qty,
                    'discrepancy_qty' => (float) $l->discrepancy_qty,
                ])->all()
                : [],
        ];
    }
}
