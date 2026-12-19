<?php

namespace Modules\Franchise\Services;

use Illuminate\Support\Facades\DB;
use Modules\Accounting\Services\ContactAccountProvisioner;
use Modules\ClientsAndSuppliers\Models\Contact;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Models\FranchiseReferenceLink;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseReferenceTypes;

/**
 * Explicit customer/supplier identity linking for franchise companies.
 * Never relies on name-only matching for ongoing resolution — IDs are authoritative.
 */
final class FranchiseIdentityLinker
{
    public function __construct(
        private readonly FranchiseAuditLogger $audit,
    ) {}

    /**
     * Ensure customer + supplier contacts exist and are linked by ID.
     * Safe for new creates and for backfilling legacy rows.
     */
    public function ensureLinked(FranchiseCompanies $company, ?array $customerAttrs = null): FranchiseCompanies
    {
        return DB::transaction(function () use ($company, $customerAttrs) {
            $company->refresh();

            $customer = $this->ensureContactLedger($this->resolveOrCreateCustomer($company, $customerAttrs));
            $supplier = $this->ensureContactLedger($this->resolveOrCreateSupplier($company));

            $before = [
                'customer_contact_id' => $company->customer_contact_id,
                'supplier_contact_id' => $company->supplier_contact_id,
            ];

            $company->customer_contact_id = $customer->id;
            $company->supplier_contact_id = $supplier->id;
            $company->save();

            $this->upsertReferenceLink(
                $company->id,
                FranchiseReferenceTypes::CUSTOMER_CONTACT,
                FranchiseReferenceTypes::SOURCE_CONTACT,
                $customer->id,
                FranchiseReferenceTypes::SOURCE_CONTACT,
                $customer->id,
                ['role' => 'franchisee_as_customer']
            );

            $this->upsertReferenceLink(
                $company->id,
                FranchiseReferenceTypes::SUPPLIER_CONTACT,
                FranchiseReferenceTypes::SOURCE_CONTACT,
                $supplier->id,
                FranchiseReferenceTypes::SOURCE_CONTACT,
                $supplier->id,
                ['role' => 'franchisor_as_supplier']
            );

            [$old, $new] = FranchiseAuditLogger::changedOnly($before, [
                'customer_contact_id' => $company->customer_contact_id,
                'supplier_contact_id' => $company->supplier_contact_id,
            ]);

            if ($old !== [] || $new !== []) {
                $this->audit->record(
                    entityType: 'franchise_companies',
                    event: FranchiseAuditEvents::IDENTITY_LINKED,
                    entityId: $company->id,
                    oldValues: $old ?: null,
                    newValues: $new ?: [
                        'customer_contact_id' => $company->customer_contact_id,
                        'supplier_contact_id' => $company->supplier_contact_id,
                    ],
                    franchiseId: $company->id,
                );
            }

            return $company->fresh();
        });
    }

    /**
     * P2-ready helper: store an explicit source→target entity link by IDs.
     *
     * @param  array<string, mixed>|null  $meta
     */
    public function linkReference(
        int $franchiseId,
        string $linkType,
        string $sourceType,
        int $sourceId,
        ?string $targetType = null,
        ?int $targetId = null,
        ?array $meta = null,
    ): FranchiseReferenceLink {
        return $this->upsertReferenceLink(
            $franchiseId,
            $linkType,
            $sourceType,
            $sourceId,
            $targetType,
            $targetId,
            $meta
        );
    }

    /**
     * Backfill all companies missing identity links (idempotent).
     */
    public function backfillMissing(): int
    {
        $count = 0;
        FranchiseCompanies::query()
            ->where(function ($q) {
                $q->whereNull('customer_contact_id')->orWhereNull('supplier_contact_id');
            })
            ->orderBy('id')
            ->chunkById(50, function ($companies) use (&$count) {
                foreach ($companies as $company) {
                    $this->ensureLinked($company);
                    $count++;
                }
            });

        return $count;
    }

    private function resolveOrCreateCustomer(FranchiseCompanies $company, ?array $attrs = null): Contact
    {
        if ($company->customer_contact_id) {
            $existing = Contact::find($company->customer_contact_id);
            if ($existing) {
                return $existing;
            }
        }

        // Legacy: contact was created without FK — recover by tax_number / email (one-time bootstrap only).
        $byTax = Contact::query()
            ->where('business_type', 'customer')
            ->where('tax_number', $company->vat_no)
            ->orderBy('id')
            ->first();
        if ($byTax) {
            return $byTax;
        }

        $byEmail = Contact::query()
            ->where('business_type', 'customer')
            ->where('email', $company->email)
            ->orderBy('id')
            ->first();
        if ($byEmail) {
            return $byEmail;
        }

        return Contact::create([
            'name' => $attrs['name'] ?? $company->name_ar,
            'business_type' => 'customer',
            'phone_number' => $attrs['phone_number'] ?? $company->tel,
            'mobile_number' => $attrs['mobile_number'] ?? $company->mobile,
            'email' => $attrs['email'] ?? $company->email,
            'point_of_sale_client' => 0,
            'tax_number' => $attrs['tax_number'] ?? $company->vat_no,
            'account_id' => $attrs['account_id'] ?? $company->account,
            'status' => 'active',
        ]);
    }

    private function resolveOrCreateSupplier(FranchiseCompanies $company): Contact
    {
        if ($company->supplier_contact_id) {
            $existing = Contact::find($company->supplier_contact_id);
            if ($existing) {
                return $existing;
            }
        }

        $link = FranchiseReferenceLink::query()
            ->where('franchise_id', $company->id)
            ->where('link_type', FranchiseReferenceTypes::SUPPLIER_CONTACT)
            ->first();
        if ($link && $link->source_id) {
            $fromLink = Contact::find($link->source_id);
            if ($fromLink) {
                return $fromLink;
            }
        }

        $marker = 'franchise-supplier:'.$company->id;
        $existing = Contact::query()
            ->where('business_type', 'supplier')
            ->where('commercial_register', $marker)
            ->orderBy('id')
            ->first();
        if ($existing) {
            return $existing;
        }

        return Contact::create([
            'name' => 'مانح — '.$company->name_ar,
            'business_type' => 'supplier',
            'phone_number' => null,
            'mobile_number' => $company->mobile,
            'email' => 'franchisor+'.$company->id.'@franchise.local',
            'point_of_sale_client' => 0,
            'tax_number' => null,
            'commercial_register' => $marker,
            'account_id' => null,
            'status' => 'active',
        ]);
    }

    /**
     * Same ledger rule as adding a customer/supplier: auto-create the leaf under
     * the parent from accounting settings (113 / 211) and keep the name in sync.
     */
    private function ensureContactLedger(Contact $contact): Contact
    {
        ContactAccountProvisioner::ensureLinked($contact);

        return $contact->fresh() ?? $contact;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function upsertReferenceLink(
        int $franchiseId,
        string $linkType,
        string $sourceType,
        int $sourceId,
        ?string $targetType,
        ?int $targetId,
        ?array $meta,
    ): FranchiseReferenceLink {
        $link = FranchiseReferenceLink::query()->updateOrCreate(
            [
                'franchise_id' => $franchiseId,
                'link_type' => $linkType,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
            ],
            [
                'target_type' => $targetType,
                'target_id' => $targetId,
                'meta' => $meta,
            ]
        );

        return $link;
    }
}
