<?php

namespace Modules\Franchise\Support;

final class FranchiseFeeTypes
{
    public const ROYALTY = 'royalty';

    public const MARKETING = 'marketing';

    public const METHOD_PERCENTAGE = 'percentage';

    public const METHOD_FIXED = 'fixed';

    public const METHOD_PERCENTAGE_WITH_MINIMUM = 'percentage_with_minimum';

    public const METHOD_TIERED = 'tiered';

    public const SCOPE_PER_ESTABLISHMENT = 'per_establishment';

    public const SCOPE_FRANCHISEE_AGGREGATE = 'franchisee_aggregate';

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return [self::ROYALTY, self::MARKETING];
    }

    /**
     * @return list<string>
     */
    public static function methods(): array
    {
        return [
            self::METHOD_PERCENTAGE,
            self::METHOD_FIXED,
            self::METHOD_PERCENTAGE_WITH_MINIMUM,
            self::METHOD_TIERED,
        ];
    }

    /**
     * @return list<string>
     */
    public static function scopes(): array
    {
        return [self::SCOPE_PER_ESTABLISHMENT, self::SCOPE_FRANCHISEE_AGGREGATE];
    }
}
