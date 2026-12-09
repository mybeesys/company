<?php

namespace Modules\Franchise\Support;

final class FranchiseVisitResults
{
    public const PASS = 'pass';

    public const FOLLOW_UP = 'follow_up';

    public const NA = 'na';

    public const UNVERIFIED = 'unverified';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::PASS, self::FOLLOW_UP, self::NA, self::UNVERIFIED];
    }

    public static function requiresNote(string $result, bool $itemRequiresNote = false): bool
    {
        if ($result === self::NA) {
            return false;
        }

        if (in_array($result, [self::FOLLOW_UP, self::UNVERIFIED], true)) {
            return true;
        }

        return $itemRequiresNote && $result === self::PASS;
    }

    public static function isOpenFollowUp(string $result): bool
    {
        return in_array($result, [self::FOLLOW_UP, self::UNVERIFIED], true);
    }
}
