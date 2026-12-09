<?php

return [
    'name' => 'Franchise',

    /*
    | Safe defaults for franchise supply cycle (overridable per tenant / company).
    | Never auto-posts final invoices or silently closes discrepancies.
    */
    'supply' => [
        'billing_trigger' => 'on_receipt_or_approval_draft',
        'allow_direct_approval_adjustment' => true,
        'auto_close_discrepancy' => false,
        'copy_supplier_cost' => false,
    ],

    /*
    | Safe defaults for royalty / marketing fee engine.
    | Never auto-posts final invoices; accruals start as calculated drafts.
    */
    'fees' => [
        'sales_basis' => 'net_before_tax_after_discounts_returns',
        'fee_posting_mode' => 'draft_pending_review',
        'exclude_shipping' => true,
        // Applied only when a tip column exists on transactions (tip_amount/tips/tip/…).
        // On current My Bee schema there is no tip column — setting is safe no-op.
        'exclude_tips' => true,
        'exclude_cancelled' => true,
        'exclude_service_fees' => true,
        'exclude_internal_consumption' => true,
        'excluded_product_ids' => [],
    ],
];
