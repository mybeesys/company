<?php

declare(strict_types=1);

namespace Modules\Franchise\Support;

/**
 * Explicit grantor / franchisee party labels for supply & fee documents.
 * Never swap customer_contact_id (franchisee-as-customer) with supplier_contact_id (grantor-as-supplier).
 */
final class FranchisePartyRoles
{
    public const GRANTOR = 'grantor';

    public const FRANCHISEE = 'franchisee';

    /** Grantor appears as supplier / seller on supply docs. */
    public const GRANTOR_AS_SUPPLIER = 'grantor_as_supplier';

    /** Franchisee appears as customer / buyer on supply docs. */
    public const FRANCHISEE_AS_CUSTOMER = 'franchisee_as_customer';

    /**
     * @return array{
     *   grantor: array{role:string, commercial_role:string, label_en:string, label_ar:string},
     *   franchisee: array{role:string, commercial_role:string, label_en:string, label_ar:string}
     * }
     */
    public static function labels(): array
    {
        return [
            'grantor' => [
                'role' => self::GRANTOR,
                'commercial_role' => self::GRANTOR_AS_SUPPLIER,
                'label_en' => 'Grantor (supplier / seller)',
                'label_ar' => 'المانح (مورّد / بائع)',
            ],
            'franchisee' => [
                'role' => self::FRANCHISEE,
                'commercial_role' => self::FRANCHISEE_AS_CUSTOMER,
                'label_en' => 'Franchisee (customer / buyer)',
                'label_ar' => 'الممنوح (عميل / مشترٍ)',
            ],
        ];
    }
}
