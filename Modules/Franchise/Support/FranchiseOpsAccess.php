<?php

namespace Modules\Franchise\Support;

use Modules\Franchise\Models\FranchiseOpsAssignee;

final class FranchiseOpsAccess
{
    public static function isAssignee(?object $user, ?int $companyId = null): bool
    {
        if (! $user || empty($user->id)) {
            return false;
        }

        $query = FranchiseOpsAssignee::query()->where('employee_id', (int) $user->id);
        if ($companyId !== null && $companyId > 0) {
            $query->where('franchise_company_id', $companyId);
        }

        return $query->exists();
    }
}
