<?php

declare(strict_types=1);

namespace Modules\Franchise\Support;

/**
 * Normalizes per-type fee configuration posted with franchise contracts.
 * Does not invent unsupported calc methods — only FranchiseFeeTypes::* values.
 */
final class FranchiseContractFeeConfig
{
    /**
     * @param  array<string, mixed>  $raw  Request "fees" bag
     * @return array<string, array<string, mixed>>
     */
    public static function normalize(?array $raw): array
    {
        if (! is_array($raw) || $raw === []) {
            return [];
        }

        $out = [];
        foreach (FranchiseFeeTypes::types() as $type) {
            if (! array_key_exists($type, $raw) || ! is_array($raw[$type])) {
                continue;
            }
            $row = $raw[$type];
            $enabledRaw = $row['enabled'] ?? false;
            // FormData may send hidden "0" + checkbox "1" as an array.
            if (is_array($enabledRaw)) {
                $enabledRaw = end($enabledRaw);
            }
            $enabled = filter_var($enabledRaw, FILTER_VALIDATE_BOOLEAN);
            $method = (string) ($row['calc_method'] ?? FranchiseFeeTypes::METHOD_PERCENTAGE);
            if (! in_array($method, FranchiseFeeTypes::methods(), true)) {
                $method = FranchiseFeeTypes::METHOD_PERCENTAGE;
            }
            $scope = (string) ($row['scope'] ?? FranchiseFeeTypes::SCOPE_PER_ESTABLISHMENT);
            if (! in_array($scope, FranchiseFeeTypes::scopes(), true)) {
                $scope = FranchiseFeeTypes::SCOPE_PER_ESTABLISHMENT;
            }

            $overrides = [];
            $salesBasis = $row['sales_basis'] ?? null;
            if (is_string($salesBasis) && $salesBasis !== '') {
                $overrides['sales_basis'] = $salesBasis;
            }
            if (array_key_exists('excluded_product_ids', $row)) {
                $ids = $row['excluded_product_ids'];
                if (is_string($ids)) {
                    $ids = preg_split('/[\s,]+/', $ids, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                }
                if (is_array($ids)) {
                    $overrides['excluded_product_ids'] = array_values(array_unique(array_filter(array_map('intval', $ids))));
                }
            }

            $tiers = null;
            if ($method === FranchiseFeeTypes::METHOD_TIERED && ! empty($row['tiers'])) {
                $tiers = is_string($row['tiers']) ? json_decode($row['tiers'], true) : $row['tiers'];
                if (! is_array($tiers)) {
                    $tiers = null;
                }
            }

            $out[$type] = [
                'enabled' => $enabled,
                'calc_method' => $method,
                'percentage' => self::nullableFloat($row['percentage'] ?? null),
                'fixed_amount' => self::nullableFloat($row['fixed_amount'] ?? null),
                'minimum_amount' => self::nullableFloat($row['minimum_amount'] ?? null),
                'tiers' => $tiers,
                'scope' => $scope,
                'sales_basis_overrides' => $overrides === [] ? null : $overrides,
                'notes' => isset($row['notes']) ? (string) $row['notes'] : null,
            ];
        }

        return $out;
    }

    /**
     * Compare material fee terms (ignores notes / ids / timestamps).
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public static function materialTermsEqual(array $a, array $b): bool
    {
        $keys = [
            'calc_method', 'percentage', 'fixed_amount', 'minimum_amount',
            'tiers', 'scope', 'sales_basis_overrides', 'is_active',
            'effective_from', 'effective_to',
        ];

        foreach ($keys as $key) {
            $left = self::normalizeComparable($a[$key] ?? null);
            $right = self::normalizeComparable($b[$key] ?? null);
            if ($left !== $right) {
                return false;
            }
        }

        return true;
    }

    /**
     * Suggested legacy reality_fees display value from royalty config.
     *
     * @param  array<string, array<string, mixed>>  $fees
     */
    public static function legacyRealityFeesFrom(array $fees): ?float
    {
        $royalty = $fees[FranchiseFeeTypes::ROYALTY] ?? null;
        if (! is_array($royalty) || empty($royalty['enabled'])) {
            return null;
        }
        if (($royalty['calc_method'] ?? null) === FranchiseFeeTypes::METHOD_PERCENTAGE
            || ($royalty['calc_method'] ?? null) === FranchiseFeeTypes::METHOD_PERCENTAGE_WITH_MINIMUM) {
            if ($royalty['percentage'] !== null) {
                return (float) $royalty['percentage'];
            }
        }

        return null;
    }

    private static function nullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return round((float) $value, 4);
    }

    private static function normalizeComparable(mixed $value): mixed
    {
        if (is_array($value)) {
            ksort($value);

            return json_encode($value);
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_float($value) || is_int($value)) {
            return round((float) $value, 4);
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return $value;
    }
}
