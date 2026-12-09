<?php

namespace Modules\Franchise\Support;

final class FranchiseSupplyStatuses
{
    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const PARTIALLY_APPROVED = 'partially_approved';

    public const PREPARING = 'preparing';

    public const SHIPPED = 'shipped';

    public const PARTIALLY_RECEIVED = 'partially_received';

    public const RECEIVED = 'received';

    public const CLOSED = 'closed';

    public const CANCELLED = 'cancelled';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::DRAFT,
            self::SUBMITTED,
            self::APPROVED,
            self::PARTIALLY_APPROVED,
            self::PREPARING,
            self::SHIPPED,
            self::PARTIALLY_RECEIVED,
            self::RECEIVED,
            self::CLOSED,
            self::CANCELLED,
        ];
    }

    /**
     * @return list<string>
     */
    public static function cancellable(): array
    {
        return [
            self::DRAFT,
            self::SUBMITTED,
            self::APPROVED,
            self::PARTIALLY_APPROVED,
            self::PREPARING,
        ];
    }

    /**
     * @return list<string>
     */
    public static function terminal(): array
    {
        return [self::CLOSED, self::CANCELLED];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::SUBMITTED, self::CANCELLED],
            self::SUBMITTED => [self::APPROVED, self::PARTIALLY_APPROVED, self::CANCELLED],
            self::APPROVED => [self::PREPARING, self::SHIPPED, self::CANCELLED],
            self::PARTIALLY_APPROVED => [self::PREPARING, self::SHIPPED, self::CANCELLED],
            self::PREPARING => [self::SHIPPED, self::CANCELLED],
            self::SHIPPED => [self::PARTIALLY_RECEIVED, self::RECEIVED],
            self::PARTIALLY_RECEIVED => [self::PARTIALLY_RECEIVED, self::RECEIVED, self::CLOSED],
            self::RECEIVED => [self::CLOSED],
            self::CLOSED => [],
            self::CANCELLED => [],
        ];
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::transitions()[$from] ?? [], true);
    }
}
