<?php

declare(strict_types=1);

namespace Modules\Accounting\Support;

use Illuminate\Http\Request;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Support\FranchiseDataAccess;

/**
 * Splits accounting reports into grantor vs franchisee books.
 * No-op unless franchise isolation applies (entitled tenant or franchisee user).
 */
final class AccountingFranchiseBookScope
{
    public const REQUEST_KEY = 'franchise_book';

    public const PARTY_GRANTOR = 'grantor';

    /**
     * Isolation must be on. Tenants without a franchise subscription never enter this path.
     */
    public static function enabled(?object $user = null): bool
    {
        return class_exists(FranchiseDataAccess::class)
            && FranchiseDataAccess::isolationApplies($user);
    }

    public static function partyKey(?Request $request = null, ?object $user = null): string
    {
        if (! self::enabled($user)) {
            return '';
        }

        if (FranchiseDataAccess::isFranchisee($user)) {
            return 'self';
        }

        $raw = (string) ($request ?? request())->input(self::REQUEST_KEY, self::PARTY_GRANTOR);
        $raw = trim($raw);
        if ($raw === '' || $raw === 'self') {
            return self::PARTY_GRANTOR;
        }
        if ($raw === self::PARTY_GRANTOR) {
            return self::PARTY_GRANTOR;
        }
        if (preg_match('/^franchisee:(\d+)$/', $raw, $m)) {
            return 'franchisee:'.(int) $m[1];
        }

        return self::PARTY_GRANTOR;
    }

    /**
     * @return list<int>|null  null = do not filter (no franchise isolation)
     */
    public static function establishmentIds(?Request $request = null, ?object $user = null): ?array
    {
        if (! self::enabled($user)) {
            return null;
        }

        $party = self::partyKey($request, $user);

        try {
            if ($party === 'self' || FranchiseDataAccess::isFranchisee($user)) {
                return FranchiseDataAccess::allowedEstablishmentIds($user) ?? [];
            }

            if (str_starts_with($party, 'franchisee:')) {
                $franchiseId = (int) substr($party, strlen('franchisee:'));
                if ($franchiseId <= 0) {
                    return [];
                }

                return Establishment::withoutGlobalScope('excludeFranchise')
                    ->where('franchise_id', $franchiseId)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->all();
            }

            return Establishment::withoutGlobalScope('excludeFranchise')
                ->where(function ($q) {
                    $q->whereNull('franchise_id')->orWhere('franchise_id', 0);
                })
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Merge a user establishment picker with the active book.
     *
     * @param  list<int|string>  $requested
     * @return list<int>|null  null = no establishment constraint
     */
    public static function establishmentScope(array $requested = [], ?Request $request = null, ?object $user = null): ?array
    {
        $requested = array_values(array_unique(array_filter(array_map('intval', $requested))));
        $book = self::establishmentIds($request, $user);
        if ($book === null) {
            return $requested === [] ? null : $requested;
        }
        if ($requested === []) {
            return $book;
        }

        return array_values(array_intersect($requested, $book));
    }

    public static function includeUntaggedJournals(?Request $request = null, ?object $user = null): bool
    {
        if (! self::enabled($user) || FranchiseDataAccess::isFranchisee($user)) {
            return false;
        }

        return self::partyKey($request, $user) === self::PARTY_GRANTOR;
    }

    /**
     * Restrict account-transaction rows (Builder, Eloquent, or join) to the active book.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder|\Illuminate\Database\Query\JoinClause  $query
     */
    public static function constrain($query, string $alias = 'AAT', ?Request $request = null, ?object $user = null): void
    {
        $requested = [];
        try {
            $req = $request ?? (function_exists('request') ? request() : null);
            if ($req) {
                $requested = array_values(array_filter(array_map(
                    'intval',
                    (array) $req->input('establishment_ids', [])
                )));
            }
        } catch (\Throwable) {
            $requested = [];
        }

        $ids = self::establishmentScope($requested, $request, $user);
        if ($ids === null) {
            return;
        }
        if ($ids === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $includeUntagged = self::includeUntaggedJournals($request, $user);
        $query->where(function ($outer) use ($alias, $ids, $includeUntagged) {
            $outer->whereExists(function ($sub) use ($alias, $ids) {
                $sub->selectRaw('1')
                    ->from('transactions as fr_book_tx')
                    ->whereColumn('fr_book_tx.id', $alias.'.transaction_id')
                    ->whereIn('fr_book_tx.establishment_id', $ids);
            })->orWhereExists(function ($sub) use ($alias, $ids) {
                $sub->selectRaw('1')
                    ->from('transaction_payments as fr_book_tp')
                    ->join('transactions as fr_book_txp', 'fr_book_txp.id', '=', 'fr_book_tp.transaction_id')
                    ->whereColumn('fr_book_tp.id', $alias.'.transaction_payment_id')
                    ->whereIn('fr_book_txp.establishment_id', $ids);
            });
            if ($includeUntagged) {
                $outer->orWhere(function ($u) use ($alias) {
                    $u->whereNull($alias.'.transaction_id')
                        ->whereNull($alias.'.transaction_payment_id');
                });
            }
        });
    }

    /**
     * Restrict commercial documents (sell / purchase ageing) by establishment.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query
     */
    public static function constrainTransactions($query, string $column = 'transactions.establishment_id', ?Request $request = null, ?object $user = null): void
    {
        $ids = self::establishmentIds($request, $user);
        if ($ids === null) {
            return;
        }
        if ($ids === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->whereIn($column, $ids);
    }

    /**
     * @return array{
     *   enabled: bool,
     *   chooser: bool,
     *   current: string,
     *   label: string,
     *   options: list<array{value: string, label: string}>
     * }
     */
    public static function viewState(?Request $request = null, ?object $user = null): array
    {
        $empty = [
            'enabled' => false,
            'chooser' => false,
            'current' => '',
            'label' => '',
            'options' => [],
        ];
        if (! self::enabled($user)) {
            return $empty;
        }

        $current = self::partyKey($request, $user);
        $isFranchisee = FranchiseDataAccess::isFranchisee($user);
        $options = [];
        if (! $isFranchisee) {
            $options[] = [
                'value' => self::PARTY_GRANTOR,
                'label' => __('accounting::lang.accounting_book_grantor'),
            ];
            try {
                $companies = FranchiseCompanies::query()
                    ->orderBy('name_ar')
                    ->get(['id', 'name_ar', 'name_en']);
                $localeAr = app()->getLocale() === 'ar';
                foreach ($companies as $company) {
                    $name = $localeAr
                        ? ($company->name_ar ?: $company->name_en)
                        : ($company->name_en ?: $company->name_ar);
                    $options[] = [
                        'value' => 'franchisee:'.(int) $company->id,
                        'label' => __('accounting::lang.accounting_book_franchisee', ['name' => $name ?: '#'.$company->id]),
                    ];
                }
            } catch (\Throwable) {
                // Hub tables missing — chooser still shows grantor only.
            }
        }

        $label = __('accounting::lang.accounting_book_grantor');
        foreach ($options as $opt) {
            if ($opt['value'] === $current) {
                $label = $opt['label'];
                break;
            }
        }
        if ($isFranchisee) {
            $label = __('accounting::lang.accounting_book_own');
        }

        return [
            'enabled' => true,
            'chooser' => ! $isFranchisee,
            'current' => $current,
            'label' => $label,
            'options' => $options,
        ];
    }
}
