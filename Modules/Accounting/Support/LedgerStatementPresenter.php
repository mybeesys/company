<?php

namespace Modules\Accounting\Support;

use App\Support\CompanyDocumentLogo;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Accounting\Models\AccountingAccount;
use Modules\Accounting\Models\AccountingAccountsTransaction;

final class LedgerStatementPresenter
{
    public static function defaultCurrency(): string
    {
        return \App\Helpers\CurrencyHelper::symbolHtml(true);
    }

    public static function companyDisplayName(?object $company, bool $localeAr): string
    {
        if (! $company) {
            return (string) config('app.name', '');
        }

        if ($localeAr) {
            return trim((string) ($company->name_ar ?? $company->name ?? ''));
        }

        return trim((string) ($company->name ?? $company->name_ar ?? ''));
    }

    /** @return list<string> */
    public static function companyAddressLines(?object $company, bool $localeAr): array
    {
        if (! $company) {
            return [];
        }

        $lines = [];
        $commercial = trim((string) ($company->commercial_name_ar ?? $company->commercial_name ?? ''));
        if ($commercial !== '' && $localeAr) {
            $lines[] = $commercial;
        }

        $national = trim((string) ($company->national_address ?? ''));
        if ($national !== '') {
            $lines[] = $national;
        }

        $street = trim((string) ($company->street_name ?? $company->address ?? ''));
        $city = trim((string) ($company->city ?? ''));
        $state = trim((string) ($company->state ?? ''));
        $postal = trim((string) ($company->postal_code ?? $company->zip_code ?? ''));

        $cityLine = collect([$street, $city, $state, $postal])->filter()->implode(', ');
        if ($cityLine !== '') {
            $lines[] = $cityLine;
        }

        $country = trim((string) ($company->country ?? ''));
        if ($country !== '') {
            $lines[] = $country;
        }

        return array_values(array_unique($lines));
    }

    public static function companyLogoPath(?object $company): ?string
    {
        return CompanyDocumentLogo::absolutePath($company);
    }

    /** URL for browser print; filesystem path for mPDF. Never the product mark. */
    public static function companyLogoSrc(?object $company, bool $forPdf = false): ?string
    {
        return CompanyDocumentLogo::src($company, $forPdf);
    }

    public static function formatDate(?string $date): string
    {
        if (! $date) {
            return '';
        }

        return Carbon::parse($date)->format('n/j/Y');
    }

    public static function formatAmount(?float $amount, bool $emptyIfZero = false): string
    {
        if ($amount === null) {
            return $emptyIfZero ? '' : '0.00';
        }
        if ($emptyIfZero && abs($amount) < 0.00001) {
            return '';
        }

        return number_format($amount, 2, '.', ',');
    }

    public static function formatSignedBalance(float $balance): string
    {
        return self::formatAmount($balance);
    }

    /**
     * @param  Collection<int, AccountingAccountsTransaction>  $transactions
     * @return list<array{
     *   date: string,
     *   ref: string,
     *   description: string,
     *   cost_center: string,
     *   added_by: string,
     *   debit: string,
     *   credit: string,
     *   balance: string,
     *   balance_raw: float,
     * }>
     */
    public static function buildLines(
        Collection $transactions,
        float $openingBalance,
        bool $isDebitNature,
        bool $localeAr,
        bool $showTransactionType,
        ?int $statementAccountId = null
    ): array {
        $balance = $openingBalance;
        $rows = [];

        foreach ($transactions as $tx) {
            $debitAmt = $tx->type === 'debit' ? (float) $tx->amount : 0.0;
            $creditAmt = $tx->type === 'credit' ? (float) $tx->amount : 0.0;

            if ($isDebitNature) {
                $balance += $debitAmt - $creditAmt;
            } else {
                $balance += $creditAmt - $debitAmt;
            }

            $ref = $tx->accTransMapping?->ref_no ?? $tx->transaction?->ref_no ?? '—';
            if ($showTransactionType && $tx->sub_type) {
                $typeLabel = \Illuminate\Support\Facades\Lang::has('accounting::lang.'.$tx->sub_type)
                    ? __('accounting::lang.'.$tx->sub_type)
                    : $tx->sub_type;
                $ref = trim($ref.' '.$typeLabel);
            }

            $description = AccountingNote::resolveForDisplay(
                $tx->note,
                $tx->accTransMapping?->note
            );

            $childPrefix = self::childAccountPrefix($tx, $statementAccountId, $localeAr);
            if ($childPrefix !== '') {
                $description = $description !== ''
                    ? $childPrefix.' — '.$description
                    : $childPrefix;
            }

            $opDate = $tx->operation_date ? (string) $tx->operation_date : null;

            $rows[] = [
                'date' => self::formatDate($opDate),
                'ref' => $ref,
                'description' => $description,
                'cost_center' => $localeAr
                    ? (string) ($tx->costCenter?->name_ar ?? $tx->costCenter?->name_en ?? '')
                    : (string) ($tx->costCenter?->name_en ?? $tx->costCenter?->name_ar ?? ''),
                'added_by' => (string) ($tx->createdBy?->name ?? ''),
                'debit' => self::formatAmount($debitAmt, true),
                'credit' => self::formatAmount($creditAmt, true),
                'balance' => self::formatSignedBalance($balance),
                'balance_raw' => $balance,
            ];
        }

        return $rows;
    }

    /**
     * When consolidating a parent ledger, label the child account on each line.
     */
    public static function childAccountPrefix(
        AccountingAccountsTransaction $tx,
        ?int $statementAccountId,
        bool $localeAr
    ): string {
        if ($statementAccountId === null || (int) $tx->accounting_account_id === $statementAccountId) {
            return '';
        }

        $child = $tx->account;
        if (! $child) {
            return '';
        }

        $name = $localeAr
            ? (string) ($child->name_ar ?: $child->name_en)
            : (string) ($child->name_en ?: $child->name_ar);
        $code = trim((string) ($child->gl_code ?? ''));

        if ($code !== '' && $name !== '') {
            return $code.' — '.$name;
        }

        return $code !== '' ? $code : $name;
    }

    public static function accountClassLabel(AccountingAccount $account, bool $localeAr): string
    {
        $primary = $account->account_primary_type
            ? (__('accounting::lang.'.$account->account_primary_type))
            : '';

        $sub = '';
        if ($account->account_sub_type) {
            $subType = $account->account_sub_type;
            $sub = $localeAr
                ? ($subType['name_ar'] ?? '')
                : ($subType['name_en'] ?? '');
        }

        return trim($primary.($sub !== '' ? ' · '.$sub : ''));
    }
}
