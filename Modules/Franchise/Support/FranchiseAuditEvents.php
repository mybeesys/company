<?php

namespace Modules\Franchise\Support;

final class FranchiseAuditEvents
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const DELETED = 'deleted';

    public const EXTENDED = 'extended';

    public const STATUS_CHANGED = 'status_changed';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const PERMISSION_SYNCED = 'permission_synced';

    public const IDENTITY_LINKED = 'identity_linked';

    public const ROLE_SYNCED = 'permission_role_synced';

    public const FEE_CALCULATED = 'fee_calculated';

    public const FEE_APPROVED = 'fee_approved';

    public const FEE_ADJUSTED = 'fee_adjusted';

    public const BILLING_DRAFT_LINKED = 'billing_draft_linked';

    public const BILLING_POSTED = 'billing_posted';

    public const BILLING_BLOCKED = 'billing_blocked';

    public const VISIT_STARTED = 'visit_started';

    public const VISIT_SUBMITTED = 'visit_submitted';

    public const VISIT_APPROVED = 'visit_approved';

    public const VISIT_CUSTOM_LIST_ADDED = 'visit_custom_list_added';

    public const VISIT_CUSTOM_LIST_REMOVED = 'visit_custom_list_removed';
}
