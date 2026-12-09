<?php

namespace Modules\Franchise\Support;

final class FranchiseFeeStatuses
{
    public const CALCULATED = 'calculated';

    public const PENDING_REVIEW = 'pending_review';

    public const APPROVED = 'approved';

    public const INVOICED = 'invoiced';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::CALCULATED,
            self::PENDING_REVIEW,
            self::APPROVED,
            self::INVOICED,
            self::PAID,
            self::CANCELLED,
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function transitions(): array
    {
        return [
            self::CALCULATED => [self::PENDING_REVIEW, self::CANCELLED],
            self::PENDING_REVIEW => [self::APPROVED, self::CANCELLED],
            self::APPROVED => [self::INVOICED],
            self::INVOICED => [self::PAID],
            self::PAID => [],
            self::CANCELLED => [],
        ];
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    /**
     * Statuses that lock the period against silent mutation / recalculation.
     *
     * @return list<string>
     */
    public static function locked(): array
    {
        return [self::APPROVED, self::INVOICED, self::PAID];
    }

    public static function isLocked(string $status): bool
    {
        return in_array($status, self::locked(), true);
    }
}
