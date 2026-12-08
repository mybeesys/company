<?php

declare(strict_types=1);

namespace Modules\Accounting\Support;

use Illuminate\Support\Collection;
use Modules\Accounting\Models\AccountingAccount;

/**
 * Detects whether the tenant COA looks like MyBee master (default-like).
 */
final class CashFlowCoaFingerprint
{
    /** Signature GL codes that strongly indicate MyBee master COA. */
    public const SIGNATURE_GLS = [
        '111',
        '112',
        '113',
        '115',
        '121',
        '123',
        '213',
        '21304',
        '211',
        '223',
        '32401',
        '31',
    ];

    /**
     * @param  Collection<int, AccountingAccount|object>|null  $accounts
     * @return array{
     *   is_default_like: bool,
     *   match_ratio: float,
     *   matched: list<string>,
     *   missing: list<string>,
     *   total_accounts: int
     * }
     */
    public static function analyze(?Collection $accounts = null): array
    {
        $accounts ??= AccountingAccount::query()
            ->get(['id', 'gl_code', 'name_ar', 'name_en']);

        $gls = $accounts
            ->map(fn ($a) => preg_replace('/[^0-9]/', '', (string) ($a->gl_code ?? '')) ?? '')
            ->filter(fn ($g) => $g !== '')
            ->unique()
            ->values()
            ->all();

        $matched = [];
        $missing = [];
        foreach (self::SIGNATURE_GLS as $sig) {
            $found = false;
            foreach ($gls as $gl) {
                if ($gl === $sig || str_starts_with($gl, $sig)) {
                    $found = true;
                    break;
                }
            }
            if ($found) {
                $matched[] = $sig;
            } else {
                $missing[] = $sig;
            }
        }

        $total = count(self::SIGNATURE_GLS);
        $ratio = $total > 0 ? round(count($matched) / $total, 4) : 0.0;

        return [
            'is_default_like' => $ratio >= 0.65,
            'match_ratio' => $ratio,
            'matched' => $matched,
            'missing' => $missing,
            'total_accounts' => $accounts->count(),
        ];
    }
}
