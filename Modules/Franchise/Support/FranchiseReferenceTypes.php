<?php

namespace Modules\Franchise\Support;

/**
 * Canonical link_type / entity type values for franchise_reference_links.
 * Product & unit types are reserved for P2 supply mapping without name/code matching.
 */
final class FranchiseReferenceTypes
{
    public const CUSTOMER_CONTACT = 'customer_contact';

    public const SUPPLIER_CONTACT = 'supplier_contact';

    /** P2-ready: HQ product id → franchisee product id */
    public const PRODUCT = 'product';

    /** P2-ready: HQ unit id → franchisee unit id */
    public const UNIT = 'unit';

    /** P2-ready: HQ ingredient id → franchisee ingredient id */
    public const INGREDIENT = 'ingredient';

    public const SOURCE_CONTACT = 'cs_contacts';

    public const SOURCE_PRODUCT = 'product_products';

    public const SOURCE_UNIT = 'product_units';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::CUSTOMER_CONTACT,
            self::SUPPLIER_CONTACT,
            self::PRODUCT,
            self::UNIT,
            self::INGREDIENT,
        ];
    }
}
