<?php

declare(strict_types=1);

namespace Modules\Accounting\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\Accounting\Models\AccountingAccount;
use Modules\Accounting\Models\CashFlowLineMap;
use Modules\Accounting\Support\CashFlowCoaFingerprint;
use Modules\Accounting\Support\CashFlowGuideCatalog;

final class CashFlowGuideService
{
    public function __construct(
        private readonly CashFlowStatementBuilder $builder = new CashFlowStatementBuilder,
    ) {}

    public function tableReady(): bool
    {
        return Schema::hasTable('cash_flow_line_maps');
    }

    /**
     * @return array{
     *   fingerprint: array<string, mixed>,
     *   sections: list<array<string, mixed>>,
     *   lines: list<array<string, mixed>>,
     *   mapped_count: int,
     *   missing_count: int,
     *   table_ready: bool
     * }
     */
    public function status(): array
    {
        $accounts = $this->loadAccounts();
        $byId = $accounts->keyBy(fn ($a) => (int) $a->id);
        $fingerprint = CashFlowCoaFingerprint::analyze($accounts);
        $saved = $this->tableReady()
            ? CashFlowLineMap::query()->get()->keyBy('line_key')
            : collect();

        $lines = [];
        $mappedCount = 0;
        $missingCount = 0;

        foreach (CashFlowGuideCatalog::entries() as $entry) {
            $key = $entry['key'];
            $suggested = $this->builder->suggestRootsForKey($key, $accounts)
                ->map(fn ($a) => (int) $a->id)
                ->values()
                ->all();

            /** @var CashFlowLineMap|null $map */
            $map = $saved->get($key);
            $savedIds = $map ? $map->normalizedAccountIds() : [];

            $effectiveIds = $savedIds !== [] ? $savedIds : $suggested;
            $status = 'missing';
            if ($savedIds !== []) {
                $status = 'mapped';
                $mappedCount++;
            } elseif ($suggested !== []) {
                $status = 'suggested';
            } elseif ($entry['mappable']) {
                $missingCount++;
            }

            $lines[] = array_merge($entry, [
                'status' => $status,
                'saved_account_ids' => $savedIds,
                'suggested_account_ids' => $suggested,
                'effective_account_ids' => $effectiveIds,
                'accounts_preview' => $this->previewAccounts($effectiveIds, $byId),
            ]);
        }

        $sections = [];
        foreach (CashFlowGuideCatalog::sectionMeta() as $sec) {
            $secLines = array_values(array_filter($lines, fn ($l) => $l['section'] === $sec['key']));
            $sections[] = array_merge($sec, [
                'lines' => $secLines,
                'missing_count' => count(array_filter($secLines, fn ($l) => $l['mappable'] && $l['status'] === 'missing')),
            ]);
        }

        return [
            'fingerprint' => $fingerprint,
            'sections' => $sections,
            'lines' => $lines,
            'mapped_count' => $mappedCount,
            'missing_count' => $missingCount,
            'table_ready' => $this->tableReady(),
        ];
    }

    /**
     * Fill empty maps from current auto-resolve suggestions.
     *
     * @return int number of lines seeded
     */
    public function seedFromAutoResolve(bool $onlyEmpty = true): int
    {
        if (! $this->tableReady()) {
            return 0;
        }

        $accounts = $this->loadAccounts();
        $saved = CashFlowLineMap::query()->get()->keyBy('line_key');
        $seeded = 0;

        foreach (CashFlowGuideCatalog::entries() as $entry) {
            if (! $entry['mappable']) {
                continue;
            }
            $key = $entry['key'];
            /** @var CashFlowLineMap|null $existing */
            $existing = $saved->get($key);
            if ($onlyEmpty && $existing && $existing->normalizedAccountIds() !== []) {
                continue;
            }

            $ids = $this->builder->suggestRootsForKey($key, $accounts)
                ->map(fn ($a) => (int) $a->id)
                ->values()
                ->all();
            if ($ids === []) {
                continue;
            }

            CashFlowLineMap::query()->updateOrCreate(
                ['line_key' => $key],
                ['account_ids' => $ids]
            );
            $seeded++;
        }

        return $seeded;
    }

    /**
     * @param  array<string, list<int|string>|int|string|null>  $payload  line_key => account id(s)
     * @return array{saved: int, cleared: int}
     */
    public function save(array $payload): array
    {
        if (! $this->tableReady()) {
            throw new \RuntimeException('cash_flow_line_maps table is missing; run tenant migrations.');
        }

        $mappable = [];
        foreach (CashFlowGuideCatalog::entries() as $entry) {
            if ($entry['mappable']) {
                $mappable[$entry['key']] = true;
            }
        }

        $validIds = AccountingAccount::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $validLookup = array_fill_keys($validIds, true);

        $saved = 0;
        $cleared = 0;

        foreach ($payload as $key => $raw) {
            $key = (string) $key;
            if (! isset($mappable[$key])) {
                continue;
            }

            $ids = $this->normalizeIncomingIds($raw);
            $ids = array_values(array_filter($ids, fn ($id) => isset($validLookup[$id])));

            if ($ids === []) {
                $deleted = CashFlowLineMap::query()->where('line_key', $key)->delete();
                if ($deleted) {
                    $cleared++;
                }
                continue;
            }

            CashFlowLineMap::query()->updateOrCreate(
                ['line_key' => $key],
                ['account_ids' => $ids]
            );
            $saved++;
        }

        return ['saved' => $saved, 'cleared' => $cleared];
    }

    /**
     * @return array<string, list<int>>
     */
    public function savedMapsByKey(): array
    {
        if (! $this->tableReady()) {
            return [];
        }

        $out = [];
        foreach (CashFlowLineMap::query()->get() as $row) {
            /** @var CashFlowLineMap $row */
            $ids = $row->normalizedAccountIds();
            if ($ids !== []) {
                $out[$row->line_key] = $ids;
            }
        }

        return $out;
    }

    /**
     * @return Collection<int, AccountingAccount>
     */
    private function loadAccounts(): Collection
    {
        $cols = [
            'id',
            'gl_code',
            'name_ar',
            'name_en',
            'parent_account_id',
            'account_primary_type',
            'account_type',
            'allow_direct_posting',
        ];
        if (Schema::hasColumn('accounting_accounts', 'coa_level')) {
            $cols[] = 'coa_level';
        }

        return AccountingAccount::query()->orderBy('gl_code')->get($cols);
    }

    /**
     * @param  list<int>  $ids
     * @param  Collection<int, AccountingAccount>  $byId
     * @return list<array{id: int, gl_code: string, name: string}>
     */
    private function previewAccounts(array $ids, Collection $byId): array
    {
        $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';
        $out = [];
        foreach ($ids as $id) {
            $acc = $byId->get((int) $id);
            if (! $acc) {
                continue;
            }
            $name = $locale === 'ar'
                ? ($acc->name_ar ?: $acc->name_en)
                : ($acc->name_en ?: $acc->name_ar);
            $out[] = [
                'id' => (int) $acc->id,
                'gl_code' => (string) $acc->gl_code,
                'name' => (string) $name,
            ];
        }

        return $out;
    }

    /**
     * @param  mixed  $raw
     * @return list<int>
     */
    private function normalizeIncomingIds(mixed $raw): array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return [];
        }
        if (! is_array($raw)) {
            $raw = [$raw];
        }

        return array_values(array_unique(array_filter(array_map('intval', $raw))));
    }
}
