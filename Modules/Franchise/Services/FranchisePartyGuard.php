<?php

declare(strict_types=1);

namespace Modules\Franchise\Services;

use Illuminate\Validation\ValidationException;
use Modules\ClientsAndSuppliers\Models\Contact;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Models\FranchiseReferenceLink;
use Modules\Franchise\Models\FranchiseSupplyOrder;
use Modules\Franchise\Support\FranchisePartyRoles;
use Modules\Franchise\Support\FranchiseReferenceTypes;

/**
 * Validates grantor/franchisee contact identities before supply billing / journals.
 */
final class FranchisePartyGuard
{
    /**
     * @return array{
     *   franchise_company_id:int,
     *   grantor: array<string, mixed>,
     *   franchisee: array<string, mixed>,
     *   customer_contact_id:int,
     *   supplier_contact_id:int
     * }
     */
    public function assertSupplyParties(FranchiseSupplyOrder $order, ?FranchiseCompanies $company = null): array
    {
        $company = $company ?? FranchiseCompanies::query()->find((int) $order->franchise_company_id);
        if (! $company) {
            throw ValidationException::withMessages([
                'franchise_company_id' => __('franchise::lang.supply_party_company_missing'),
            ]);
        }

        $customerId = (int) ($order->customer_contact_id ?: $company->customer_contact_id);
        $supplierId = (int) ($order->supplier_contact_id ?: $company->supplier_contact_id);

        if ($customerId <= 0 || $supplierId <= 0) {
            throw ValidationException::withMessages([
                'parties' => __('franchise::lang.supply_party_contacts_required'),
            ]);
        }

        if ($customerId === $supplierId) {
            throw ValidationException::withMessages([
                'parties' => __('franchise::lang.supply_party_contacts_must_differ'),
            ]);
        }

        if ((int) $company->customer_contact_id > 0 && $customerId !== (int) $company->customer_contact_id) {
            throw ValidationException::withMessages([
                'customer_contact_id' => __('franchise::lang.supply_party_customer_mismatch'),
            ]);
        }

        if ((int) $company->supplier_contact_id > 0 && $supplierId !== (int) $company->supplier_contact_id) {
            throw ValidationException::withMessages([
                'supplier_contact_id' => __('franchise::lang.supply_party_supplier_mismatch'),
            ]);
        }

        $customer = Contact::query()->find($customerId);
        $supplier = Contact::query()->find($supplierId);

        if (! $customer || ! $supplier) {
            throw ValidationException::withMessages([
                'parties' => __('franchise::lang.supply_party_contact_not_found'),
            ]);
        }

        if (! $this->contactLooksLikeCustomer($customer)) {
            throw ValidationException::withMessages([
                'customer_contact_id' => __('franchise::lang.supply_party_customer_type_invalid'),
            ]);
        }

        if (! $this->contactLooksLikeSupplier($supplier)) {
            throw ValidationException::withMessages([
                'supplier_contact_id' => __('franchise::lang.supply_party_supplier_type_invalid'),
            ]);
        }

        $this->assertReferenceLinksConsistent((int) $company->id, $customerId, $supplierId);

        return $this->describe($order, $company, $customer, $supplier);
    }

    /**
     * @return array{
     *   franchise_company_id:int,
     *   grantor: array<string, mixed>,
     *   franchisee: array<string, mixed>,
     *   customer_contact_id:?int,
     *   supplier_contact_id:?int
     * }
     */
    public function describe(
        FranchiseSupplyOrder $order,
        ?FranchiseCompanies $company = null,
        ?Contact $customer = null,
        ?Contact $supplier = null,
    ): array {
        $company = $company ?? FranchiseCompanies::query()->find((int) $order->franchise_company_id);
        $customerId = (int) ($order->customer_contact_id ?: ($company?->customer_contact_id ?? 0));
        $supplierId = (int) ($order->supplier_contact_id ?: ($company?->supplier_contact_id ?? 0));
        $customer = $customer ?? ($customerId > 0 ? Contact::query()->find($customerId) : null);
        $supplier = $supplier ?? ($supplierId > 0 ? Contact::query()->find($supplierId) : null);
        $labels = FranchisePartyRoles::labels();

        return [
            'franchise_company_id' => (int) $order->franchise_company_id,
            'customer_contact_id' => $customerId > 0 ? $customerId : null,
            'supplier_contact_id' => $supplierId > 0 ? $supplierId : null,
            'grantor' => array_merge($labels['grantor'], [
                'contact_id' => $supplierId > 0 ? $supplierId : null,
                'contact_name' => $supplier?->name,
                'business_type' => $supplier?->business_type,
                'invoice_side' => 'sales_seller_and_purchase_supplier',
            ]),
            'franchisee' => array_merge($labels['franchisee'], [
                'contact_id' => $customerId > 0 ? $customerId : null,
                'contact_name' => $customer?->name,
                'business_type' => $customer?->business_type,
                'company_name_ar' => $company?->name_ar,
                'company_name_en' => $company?->name_en,
                'invoice_side' => 'sales_customer_and_purchase_buyer',
            ]),
        ];
    }

    public function contactLooksLikeCustomer(Contact $contact): bool
    {
        $type = strtolower(trim((string) ($contact->business_type ?? '')));

        return $type === '' || $type === 'customer' || str_contains($type, 'customer');
    }

    public function contactLooksLikeSupplier(Contact $contact): bool
    {
        $type = strtolower(trim((string) ($contact->business_type ?? '')));

        return $type === '' || $type === 'supplier' || str_contains($type, 'supplier');
    }

    private function assertReferenceLinksConsistent(int $franchiseId, int $customerId, int $supplierId): void
    {
        $customerLink = FranchiseReferenceLink::query()
            ->where('franchise_id', $franchiseId)
            ->where('link_type', FranchiseReferenceTypes::CUSTOMER_CONTACT)
            ->first();
        if ($customerLink && (int) $customerLink->source_id > 0 && (int) $customerLink->source_id !== $customerId) {
            throw ValidationException::withMessages([
                'customer_contact_id' => __('franchise::lang.supply_party_customer_link_mismatch'),
            ]);
        }

        $supplierLink = FranchiseReferenceLink::query()
            ->where('franchise_id', $franchiseId)
            ->where('link_type', FranchiseReferenceTypes::SUPPLIER_CONTACT)
            ->first();
        if ($supplierLink && (int) $supplierLink->source_id > 0 && (int) $supplierLink->source_id !== $supplierId) {
            throw ValidationException::withMessages([
                'supplier_contact_id' => __('franchise::lang.supply_party_supplier_link_mismatch'),
            ]);
        }
    }
}
