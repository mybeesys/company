<?php

namespace Modules\Zatca\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\General\Models\Transaction;
use Modules\Zatca\Jobs\SyncSellInvoiceToZatcaJob;
use Modules\Zatca\Models\ZatcaInvoiceSync;
use Modules\Zatca\Models\ZatcaSetting;
use Throwable;

class ZatcaAutoSyncService
{
    public function __construct(
        private readonly ZatcaSellSyncService $sellSync
    ) {}

    /**
     * Queue/run instant sync after a sell invoice or credit note is created.
     */
    public function queueIfInstant(int $transactionId): void
    {
        try {
            $transaction = Transaction::query()->find($transactionId);
            $setting = ZatcaSetting::forTransaction($transaction);
            if ((string) $setting->auto_sync_mode !== 'instant' || ! $setting->isConfigured()) {
                return;
            }

            SyncSellInvoiceToZatcaJob::dispatch(
                $transactionId,
                tenant('id') ? (string) tenant('id') : null
            )->afterResponse();
        } catch (Throwable $e) {
            Log::warning('ZATCA instant sync dispatch failed', [
                'transaction_id' => $transactionId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Sync a single sell / sell-return (used by job / daily command).
     * Never throws to the HTTP create path.
     */
    public function syncTransaction(int $transactionId): void
    {
        try {
            $transaction = Transaction::query()
                ->whereIn('type', ['sell', 'sell-return'])
                ->whereIn('status', ['approved', 'final'])
                ->with(['client.billingAddress', 'sell_lines.product', 'purchases_lines.product'])
                ->find($transactionId);

            if (! $transaction) {
                return;
            }

            $setting = ZatcaSetting::forTransaction($transaction);
            if (! $setting->isConfigured()) {
                return;
            }

            $reportType = $this->resolveReportType($transaction);
            $this->sellSync->syncOne($transaction, $reportType, $setting);
        } catch (Throwable $e) {
            Log::warning('ZATCA auto sync failed', [
                'transaction_id' => $transactionId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Sync pending/failed sells and credit notes for daily mode.
     *
     * @return array{success: int, failed: int}
     */
    public function syncPendingForDaily(): array
    {
        $success = 0;
        $failed = 0;

        foreach (ZatcaSetting::configuredOwners() as $setting) {
            if ((string) $setting->auto_sync_mode !== 'daily') {
                continue;
            }

            // Tax invoices first so credit notes can reference synced parents.
            foreach (['sell', 'sell-return'] as $type) {
                foreach ($this->pendingTransactionsForSetting($setting, $type) as $transaction) {
                    $result = $this->sellSync->syncOne(
                        $transaction,
                        $this->resolveReportType($transaction),
                        $setting->fresh()
                    );
                    if ($result['success']) {
                        $success++;
                    } else {
                        $failed++;
                    }
                }
            }
        }

        return compact('success', 'failed');
    }

    /**
     * @return \Illuminate\Support\Collection<int, Transaction>
     */
    private function pendingTransactionsForSetting(ZatcaSetting $setting, string $type)
    {
        $query = Transaction::query()
            ->where('type', $type)
            ->whereIn('status', ['approved', 'final'])
            ->with(['client.billingAddress', 'sell_lines.product', 'purchases_lines.product'])
            ->whereDoesntHave('zatcaInvoiceSync', function ($q) {
                $q->where('status', ZatcaInvoiceSync::STATUS_SYNCED);
            });

        $this->constrainTransactionsToSettingOwner($query, $setting);

        return $query->orderBy('id')->limit(200)->get();
    }

    private function constrainTransactionsToSettingOwner($query, ZatcaSetting $setting): void
    {
        if (! Schema::hasColumn('zatca_settings', 'franchise_company_id')) {
            return;
        }

        try {
            if (! class_exists(FranchiseDataAccess::class) || ! FranchiseDataAccess::isolationApplies()) {
                return;
            }
        } catch (Throwable) {
            return;
        }

        $franchiseCompanyId = (int) ($setting->franchise_company_id ?? 0);
        if ($franchiseCompanyId > 0) {
            $ids = Establishment::withoutGlobalScope('excludeFranchise')
                ->where('franchise_id', $franchiseCompanyId)
                ->pluck('id');
            $query->whereIn('establishment_id', $ids->isEmpty() ? [0] : $ids->all());

            return;
        }

        $franchiseEstIds = Establishment::withoutGlobalScope('excludeFranchise')
            ->whereNotNull('franchise_id')
            ->where('franchise_id', '>', 0)
            ->pluck('id');
        if ($franchiseEstIds->isNotEmpty()) {
            $query->whereNotIn('establishment_id', $franchiseEstIds->all());
        }
    }

    private function resolveReportType(Transaction $transaction): string
    {
        if ((string) $transaction->type === 'sell-return' && $transaction->parent_id) {
            $parentSync = ZatcaInvoiceSync::query()
                ->where('transaction_id', $transaction->parent_id)
                ->where('status', ZatcaInvoiceSync::STATUS_SYNCED)
                ->first();
            $parentType = strtoupper((string) ($parentSync?->report_type ?? ''));
            if (in_array($parentType, ['B2C', 'B2B'], true)) {
                return $parentType;
            }
        }

        $contact = $transaction->client;
        if (! $contact && $transaction->parent_id) {
            $contact = Transaction::query()->with('client')->find($transaction->parent_id)?->client;
        }

        $tax = preg_replace('/\D+/', '', (string) ($contact?->tax_number ?? '')) ?: '';

        if ($tax !== '' && preg_match('/^3\d{13}3$/', $tax)) {
            return 'B2B';
        }

        return 'B2C';
    }
}
