<?php

namespace Modules\Franchise\Support;

final class FranchiseVisitStatuses
{
    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const CANCELLED = 'cancelled';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::DRAFT, self::SUBMITTED, self::APPROVED, self::CANCELLED];
    }

    public static function canTransition(string $from, string $to): bool
    {
        return match ($from) {
            self::DRAFT => in_array($to, [self::SUBMITTED, self::CANCELLED], true),
            self::SUBMITTED => in_array($to, [self::APPROVED, self::DRAFT], true),
            default => false,
        };
    }

    public static function isLocked(string $status): bool
    {
        return in_array($status, [self::APPROVED, self::CANCELLED], true);
    }

    public static function isEditable(string $status): bool
    {
        return $status === self::DRAFT;
    }
}
