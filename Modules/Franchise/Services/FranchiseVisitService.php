<?php

namespace Modules\Franchise\Services;

use Illuminate\Support\Facades\DB;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Models\FranchiseVisit;
use Modules\Franchise\Models\FranchiseVisitCustomItem;
use Modules\Franchise\Models\FranchiseVisitCustomList;
use Modules\Franchise\Models\FranchiseVisitResult;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchiseVisitChecklistCatalog;
use Modules\Franchise\Support\FranchiseVisitKinds;
use Modules\Franchise\Support\FranchiseVisitResults;
use Modules\Franchise\Support\FranchiseVisitStatuses;
use RuntimeException;

final class FranchiseVisitService
{
    public function __construct(
        private readonly FranchiseAuditLogger $audit,
    ) {}

    public function start(int $franchiseCompanyId, int $establishmentId, ?int $actorId = null, string $kind = FranchiseVisitKinds::EVALUATION): FranchiseVisit
    {
        FranchiseDataAccess::assertCanAccessCompany($franchiseCompanyId);

        $company = FranchiseCompanies::query()->findOrFail($franchiseCompanyId);
        $branch = Establishment::withoutGlobalScope('excludeFranchise')->findOrFail($establishmentId);

        if ((int) $branch->franchise_id !== (int) $company->id || ! $branch->is_franchise) {
            abort(422, __('franchise::lang.visit_branch_mismatch'));
        }

        FranchiseDataAccess::assertCanAccessEstablishment((int) $branch->id);

        $kind = $kind === FranchiseVisitKinds::OPS ? FranchiseVisitKinds::OPS : FranchiseVisitKinds::EVALUATION;
        $payload = $this->payloadWithActiveLibrary();
        $actorId = $actorId ?? (int) auth()->id();
        $itemCount = count(FranchiseVisitChecklistCatalog::flattenItems($payload));

        return DB::transaction(function () use ($company, $branch, $payload, $actorId, $kind, $itemCount) {
            $visit = FranchiseVisit::query()->create([
                'reference_no' => $this->nextReference($kind),
                'franchise_company_id' => $company->id,
                'establishment_id' => $branch->id,
                'supervisor_id' => $actorId ?: null,
                'kind' => $kind,
                'template_code' => $payload['code'],
                'template_version' => (int) $payload['version'],
                'template_snapshot' => $payload,
                'status' => FranchiseVisitStatuses::DRAFT,
                'visited_at' => now(),
                'summary' => $this->emptySummary($itemCount),
            ]);

            $sort = 0;
            foreach (FranchiseVisitChecklistCatalog::flattenItems($payload) as $item) {
                FranchiseVisitResult::query()->create([
                    'visit_id' => $visit->id,
                    'item_key' => $item['key'],
                    'group_id' => $item['group_id'],
                    'list_id' => $item['list_id'],
                    'label_ar' => $item['label_ar'],
                    'label_en' => $item['label_en'],
                    'is_critical' => $item['critical'],
                    'requires_note' => $item['requires_note'],
                    'sort_order' => $sort++,
                    'result' => null,
                    'notes' => null,
                ]);
            }

            $this->audit->record(
                entityType: 'franchise_visit',
                event: FranchiseAuditEvents::VISIT_STARTED,
                entityId: (int) $visit->id,
                newValues: [
                    'reference_no' => $visit->reference_no,
                    'template_code' => $visit->template_code,
                    'template_version' => $visit->template_version,
                ],
                franchiseId: (int) $company->id,
                establishmentId: (int) $branch->id,
                actorId: $actorId ?: null,
            );

            return $visit->fresh(['results']);
        });
    }

    /**
     * @param  array<string, array{result?: string|null, notes?: string|null}>  $answers
     */
    public function save(FranchiseVisit $visit, array $answers, ?string $supervisorNotes = null): FranchiseVisit
    {
        $this->assertEditable($visit);

        DB::transaction(function () use ($visit, $answers, $supervisorNotes) {
            foreach ($visit->results as $row) {
                $answer = $answers[$row->item_key] ?? null;
                if (! is_array($answer)) {
                    continue;
                }
                $result = trim((string) ($answer['result'] ?? ''));
                $notes = trim((string) ($answer['notes'] ?? ''));
                $row->result = $result === '' ? null : $result;
                $row->notes = $notes === '' ? null : $notes;
                $row->save();
            }

            if ($supervisorNotes !== null) {
                $visit->supervisor_notes = $supervisorNotes === '' ? null : $supervisorNotes;
            }

            $visit->summary = $this->summarize($visit->fresh(['results']));
            $visit->save();
        });

        return $visit->fresh(['results', 'company', 'establishment', 'supervisor']);
    }

    /**
     * @param  array<string, array{result?: string|null, notes?: string|null}>  $answers
     */
    public function submit(FranchiseVisit $visit, array $answers, ?string $supervisorNotes = null, ?int $actorId = null): FranchiseVisit
    {
        $visit = $this->save($visit, $answers, $supervisorNotes);
        $persisted = [];
        foreach ($visit->results as $row) {
            $persisted[$row->item_key] = [
                'result' => (string) ($row->result ?? ''),
                'notes' => (string) ($row->notes ?? ''),
            ];
        }
        $errors = FranchiseVisitChecklistCatalog::validationErrors($persisted, $visit->template_snapshot);
        if ($errors !== []) {
            throw new RuntimeException(__('franchise::lang.visit_incomplete'));
        }

        if (! FranchiseVisitStatuses::canTransition((string) $visit->status, FranchiseVisitStatuses::SUBMITTED)) {
            throw new RuntimeException(__('franchise::lang.visit_invalid_transition'));
        }

        $actorId = $actorId ?? (int) auth()->id();
        $visit->status = FranchiseVisitStatuses::SUBMITTED;
        $visit->submitted_at = now();
        $visit->submitted_by = $actorId ?: null;
        $visit->summary = $this->summarize($visit);
        $visit->save();

        $this->audit->record(
            entityType: 'franchise_visit',
            event: FranchiseAuditEvents::VISIT_SUBMITTED,
            entityId: (int) $visit->id,
            newValues: ['status' => $visit->status, 'summary' => $visit->summary],
            franchiseId: (int) $visit->franchise_company_id,
            establishmentId: (int) $visit->establishment_id,
            actorId: $actorId ?: null,
        );

        return $visit->fresh(['results', 'company', 'establishment', 'supervisor']);
    }

    public function approve(FranchiseVisit $visit, ?int $actorId = null): FranchiseVisit
    {
        if (! FranchiseVisitStatuses::canTransition((string) $visit->status, FranchiseVisitStatuses::APPROVED)) {
            throw new RuntimeException(__('franchise::lang.visit_invalid_transition'));
        }

        $actorId = $actorId ?? (int) auth()->id();
        $visit->status = FranchiseVisitStatuses::APPROVED;
        $visit->approved_at = now();
        $visit->approved_by = $actorId ?: null;
        $visit->save();

        $this->audit->record(
            entityType: 'franchise_visit',
            event: FranchiseAuditEvents::VISIT_APPROVED,
            entityId: (int) $visit->id,
            newValues: ['status' => $visit->status],
            franchiseId: (int) $visit->franchise_company_id,
            establishmentId: (int) $visit->establishment_id,
            actorId: $actorId ?: null,
        );

        return $visit->fresh(['results', 'company', 'establishment', 'supervisor']);
    }

    public function cancel(FranchiseVisit $visit, ?int $actorId = null): void
    {
        if (! FranchiseVisitStatuses::canTransition((string) $visit->status, FranchiseVisitStatuses::CANCELLED)) {
            throw new RuntimeException(__('franchise::lang.visit_invalid_transition'));
        }

        $visit->status = FranchiseVisitStatuses::CANCELLED;
        $visit->cancelled_at = now();
        $visit->cancelled_by = $actorId ?? auth()->id();
        $visit->save();
    }

    /**
     * Open follow-ups from the latest submitted/approved visit for this branch.
     * @param  list<array{label_ar: string, label_en?: string, is_critical?: bool, requires_note?: bool}>  $items
     */
    public function addCustomList(
        FranchiseVisit $visit,
        string $titleAr,
        string $titleEn,
        array $items,
        bool $saveToLibrary = true,
        ?int $actorId = null,
    ): FranchiseVisit {
        $this->assertEditable($visit);

        $titleAr = trim($titleAr);
        $titleEn = trim($titleEn);
        if (mb_strlen($titleAr) < 3) {
            throw new RuntimeException(__('franchise::lang.visit_custom_title_required'));
        }
        if ($titleEn === '') {
            $titleEn = $titleAr;
        }
        $cleanItems = $this->normalizeCustomItems($items);
        if ($cleanItems === []) {
            throw new RuntimeException(__('franchise::lang.visit_custom_items_required'));
        }

        $actorId = $actorId ?? (int) auth()->id();

        return DB::transaction(function () use ($visit, $titleAr, $titleEn, $cleanItems, $saveToLibrary, $actorId) {
            $onVisit = FranchiseVisitChecklistCatalog::customListsFromSnapshot($visit->template_snapshot);
            if (count($onVisit) >= 20) {
                throw new RuntimeException(__('franchise::lang.visit_custom_list_limit'));
            }

            $list = FranchiseVisitCustomList::query()->create([
                'title_ar' => $titleAr,
                'title_en' => $titleEn,
                'is_active' => $saveToLibrary,
                'created_by' => $actorId ?: null,
            ]);
            foreach ($cleanItems as $i => $row) {
                FranchiseVisitCustomItem::query()->create([
                    'list_id' => $list->id,
                    'label_ar' => $row['label_ar'],
                    'label_en' => $row['label_en'],
                    'is_critical' => $row['is_critical'],
                    'requires_note' => $row['requires_note'],
                    'sort_order' => $i,
                ]);
            }
            $list->load('items');

            return $this->attachLibraryListToVisit($visit->fresh(['results']), $list, $actorId);
        });
    }

    public function applyLibraryList(FranchiseVisit $visit, int $libraryId, ?int $actorId = null): FranchiseVisit
    {
        $this->assertEditable($visit);
        $list = FranchiseVisitCustomList::query()->with('items')->findOrFail($libraryId);
        if ($list->items->isEmpty()) {
            throw new RuntimeException(__('franchise::lang.visit_custom_items_required'));
        }

        return $this->attachLibraryListToVisit($visit, $list, $actorId ?? (int) auth()->id());
    }

    /**
     * @param  array{label_ar: string, label_en?: string, is_critical?: bool, requires_note?: bool}  $item
     */
    public function addCustomItem(FranchiseVisit $visit, string $listId, array $item, bool $saveToLibrary = true, ?int $actorId = null): FranchiseVisit
    {
        $this->assertEditable($visit);

        $clean = $this->normalizeCustomItems([$item]);
        if ($clean === []) {
            throw new RuntimeException(__('franchise::lang.visit_custom_item_label_required'));
        }
        $row = $clean[0];
        $actorId = $actorId ?? (int) auth()->id();

        return DB::transaction(function () use ($visit, $listId, $row, $saveToLibrary, $actorId) {
            $located = FranchiseVisitChecklistCatalog::findList($visit->template_snapshot, $listId);
            if ($located === null) {
                throw new RuntimeException(__('franchise::lang.visit_custom_list_missing'));
            }
            if (count($located['list']['items'] ?? []) >= 40) {
                throw new RuntimeException(__('franchise::lang.visit_custom_item_limit'));
            }

            $library = $this->libraryForList($listId, $located['list'], $saveToLibrary, $actorId);
            $created = FranchiseVisitCustomItem::query()->create([
                'list_id' => $library->id,
                'label_ar' => $row['label_ar'],
                'label_en' => $row['label_en'],
                'is_critical' => $row['is_critical'],
                'requires_note' => $row['requires_note'],
                'sort_order' => count($located['list']['items'] ?? []),
            ]);

            $snapshotItem = [
                'key' => FranchiseVisitChecklistCatalog::itemKey((int) $library->id, (int) $created->id),
                'label_ar' => $row['label_ar'],
                'label_en' => $row['label_en'],
                'critical' => $row['is_critical'],
                'requires_note' => $row['requires_note'],
                'custom' => true,
            ];

            $visit->template_snapshot = FranchiseVisitChecklistCatalog::appendItemsToList(
                $visit->template_snapshot ?? [],
                $listId,
                [$snapshotItem]
            );
            $this->createResultRow($visit, $snapshotItem, $located['group_id'], $listId);
            $visit->summary = $this->summarize($visit->fresh(['results']));
            $visit->save();

            return $visit->fresh(['results']);
        });
    }

    public function removeCustomList(FranchiseVisit $visit, string $listId, ?int $actorId = null): FranchiseVisit
    {
        $this->assertEditable($visit);
        if (! FranchiseVisitChecklistCatalog::isCustomListId($listId)) {
            throw new RuntimeException(__('franchise::lang.visit_custom_locked_standard'));
        }

        return DB::transaction(function () use ($visit, $listId, $actorId) {
            $lists = FranchiseVisitChecklistCatalog::customListsFromSnapshot($visit->template_snapshot);
            $kept = [];
            $removed = null;
            foreach ($lists as $list) {
                if (($list['id'] ?? '') === $listId) {
                    $removed = $list;
                    continue;
                }
                $kept[] = $list;
            }
            if ($removed === null) {
                throw new RuntimeException(__('franchise::lang.visit_custom_list_missing'));
            }

            $visit->template_snapshot = FranchiseVisitChecklistCatalog::mergeCustomLists(
                $visit->template_snapshot ?? [],
                $kept
            );
            FranchiseVisitResult::query()
                ->where('visit_id', $visit->id)
                ->where('list_id', $listId)
                ->delete();

            $visit->summary = $this->summarize($visit->fresh(['results']));
            $visit->save();

            $this->audit->record(
                entityType: 'franchise_visit',
                event: FranchiseAuditEvents::VISIT_CUSTOM_LIST_REMOVED,
                entityId: (int) $visit->id,
                newValues: ['list_id' => $listId, 'title_ar' => $removed['title_ar'] ?? null],
                franchiseId: (int) $visit->franchise_company_id,
                establishmentId: (int) $visit->establishment_id,
                actorId: $actorId ?? auth()->id(),
            );

            return $visit->fresh(['results']);
        });
    }

    public function removeCustomItem(FranchiseVisit $visit, string $itemKey, ?int $actorId = null): FranchiseVisit
    {
        $this->assertEditable($visit);
        if (! FranchiseVisitChecklistCatalog::isCustomItemKey($itemKey)) {
            throw new RuntimeException(__('franchise::lang.visit_custom_locked_standard'));
        }

        return DB::transaction(function () use ($visit, $itemKey) {
            $before = json_encode($visit->template_snapshot);
            $visit->template_snapshot = FranchiseVisitChecklistCatalog::removeItemFromSnapshot(
                $visit->template_snapshot ?? [],
                $itemKey
            );
            if (json_encode($visit->template_snapshot) === $before) {
                throw new RuntimeException(__('franchise::lang.visit_custom_item_missing'));
            }

            FranchiseVisitResult::query()
                ->where('visit_id', $visit->id)
                ->where('item_key', $itemKey)
                ->delete();
            $visit->summary = $this->summarize($visit->fresh(['results']));
            $visit->save();

            return $visit->fresh(['results']);
        });
    }

    /**
     * Active grantor library lists not yet attached to this visit.
     *
     * @return list<FranchiseVisitCustomList>
     */
    public function unusedLibraryLists(FranchiseVisit $visit): array
    {
        $attached = [];
        foreach (FranchiseVisitChecklistCatalog::customListsFromSnapshot($visit->template_snapshot) as $list) {
            $id = (int) ($list['library_id'] ?? FranchiseVisitChecklistCatalog::libraryIdFromListId((string) ($list['id'] ?? '')) ?? 0);
            if ($id > 0) {
                $attached[] = $id;
            }
        }

        return FranchiseVisitCustomList::query()
            ->where('is_active', true)
            ->whereNull('host_list_id')
            ->with('items')
            ->orderBy('id')
            ->get()
            ->filter(fn (FranchiseVisitCustomList $list) => ! in_array((int) $list->id, $attached, true) && $list->items->isNotEmpty())
            ->values()
            ->all();
    }

    /**
     * Open follow-ups from the latest submitted/approved visit for this branch.
     *
     * @return list<FranchiseVisitResult>
     */
    public function openFollowUps(int $establishmentId, ?int $exceptVisitId = null, string $kind = FranchiseVisitKinds::EVALUATION): array
    {
        $previous = FranchiseVisit::query()
            ->where('establishment_id', $establishmentId)
            ->where('kind', $kind === FranchiseVisitKinds::OPS ? FranchiseVisitKinds::OPS : FranchiseVisitKinds::EVALUATION)
            ->whereIn('status', [FranchiseVisitStatuses::SUBMITTED, FranchiseVisitStatuses::APPROVED])
            ->when($exceptVisitId, fn ($q) => $q->where('id', '!=', $exceptVisitId))
            ->latest('id')
            ->first();

        if (! $previous) {
            return [];
        }

        return $previous->results()
            ->whereIn('result', [FranchiseVisitResults::FOLLOW_UP, FranchiseVisitResults::UNVERIFIED])
            ->get()
            ->all();
    }

    /**
     * @return array<string, int>
     */
    public function summarize(FranchiseVisit $visit): array
    {
        $counts = [
            'total' => 0,
            'answered' => 0,
            FranchiseVisitResults::PASS => 0,
            FranchiseVisitResults::FOLLOW_UP => 0,
            FranchiseVisitResults::NA => 0,
            FranchiseVisitResults::UNVERIFIED => 0,
            'critical_open' => 0,
        ];

        foreach ($visit->results as $row) {
            $counts['total']++;
            $result = (string) ($row->result ?? '');
            if ($result !== '') {
                $counts['answered']++;
                if (isset($counts[$result])) {
                    $counts[$result]++;
                }
            }
            if ($row->is_critical && FranchiseVisitResults::isOpenFollowUp($result)) {
                $counts['critical_open']++;
            }
        }

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    private function emptySummary(int $total): array
    {
        return [
            'total' => $total,
            'answered' => 0,
            FranchiseVisitResults::PASS => 0,
            FranchiseVisitResults::FOLLOW_UP => 0,
            FranchiseVisitResults::NA => 0,
            FranchiseVisitResults::UNVERIFIED => 0,
            'critical_open' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadWithActiveLibrary(): array
    {
        $payload = FranchiseVisitChecklistCatalog::payload();
        $library = FranchiseVisitCustomList::query()
            ->where('is_active', true)
            ->with('items')
            ->orderBy('id')
            ->get();

        $standalone = [];
        foreach ($library as $list) {
            $row = $list->toCatalogArray();
            if (! empty($row['host_list_id'])) {
                $extras = FranchiseVisitChecklistCatalog::snapshotListsFromLibrary([$row]);
                if ($extras !== []) {
                    $payload = FranchiseVisitChecklistCatalog::appendItemsToList(
                        $payload,
                        (string) $row['host_list_id'],
                        $extras[0]['items']
                    );
                }
                continue;
            }
            $standalone[] = $row;
        }

        $custom = FranchiseVisitChecklistCatalog::snapshotListsFromLibrary($standalone);
        if ($custom === []) {
            return $payload;
        }

        return FranchiseVisitChecklistCatalog::mergeCustomLists($payload, $custom);
    }

    /**
     * @param  array<string, mixed>  $hostList
     */
    private function libraryForList(string $listId, array $hostList, bool $saveToLibrary, ?int $actorId): FranchiseVisitCustomList
    {
        $libraryId = FranchiseVisitChecklistCatalog::libraryIdFromListId($listId);
        if ($libraryId !== null) {
            $row = FranchiseVisitCustomList::query()->findOrFail($libraryId);
            if ($saveToLibrary && ! $row->is_active) {
                $row->is_active = true;
                $row->save();
            }

            return $row;
        }

        $row = FranchiseVisitCustomList::query()->where('host_list_id', $listId)->first();
        if ($row) {
            if ($saveToLibrary && ! $row->is_active) {
                $row->is_active = true;
                $row->save();
            }

            return $row;
        }

        return FranchiseVisitCustomList::query()->create([
            'title_ar' => (string) ($hostList['title_ar'] ?? $listId),
            'title_en' => (string) ($hostList['title_en'] ?? $hostList['title_ar'] ?? $listId),
            'host_list_id' => $listId,
            'is_active' => $saveToLibrary,
            'created_by' => $actorId ?: null,
        ]);
    }

    private function attachLibraryListToVisit(FranchiseVisit $visit, FranchiseVisitCustomList $list, ?int $actorId): FranchiseVisit
    {
        if (filled($list->host_list_id)) {
            throw new RuntimeException(__('franchise::lang.visit_custom_list_already'));
        }

        return DB::transaction(function () use ($visit, $list, $actorId) {
            $snapshotLists = FranchiseVisitChecklistCatalog::snapshotListsFromLibrary([$list->toCatalogArray()]);
            if ($snapshotLists === []) {
                throw new RuntimeException(__('franchise::lang.visit_custom_items_required'));
            }
            $incoming = $snapshotLists[0];
            $onVisit = FranchiseVisitChecklistCatalog::customListsFromSnapshot($visit->template_snapshot);
            foreach ($onVisit as $existing) {
                if (($existing['id'] ?? '') === $incoming['id']) {
                    throw new RuntimeException(__('franchise::lang.visit_custom_list_already'));
                }
            }
            if (count($onVisit) >= 20) {
                throw new RuntimeException(__('franchise::lang.visit_custom_list_limit'));
            }
            $onVisit[] = $incoming;
            $visit->template_snapshot = FranchiseVisitChecklistCatalog::mergeCustomLists(
                $visit->template_snapshot ?? [],
                $onVisit
            );

            foreach ($incoming['items'] as $item) {
                $this->createResultRow(
                    $visit,
                    $item,
                    FranchiseVisitChecklistCatalog::CUSTOM_GROUP_ID,
                    (string) $incoming['id']
                );
            }

            $visit->summary = $this->summarize($visit->fresh(['results']));
            $visit->save();

            $this->audit->record(
                entityType: 'franchise_visit',
                event: FranchiseAuditEvents::VISIT_CUSTOM_LIST_ADDED,
                entityId: (int) $visit->id,
                newValues: [
                    'list_id' => $incoming['id'],
                    'title_ar' => $incoming['title_ar'],
                    'item_count' => count($incoming['items']),
                ],
                franchiseId: (int) $visit->franchise_company_id,
                establishmentId: (int) $visit->establishment_id,
                actorId: $actorId,
            );

            return $visit->fresh(['results']);
        });
    }

    /**
     * @param  array{key: string, label_ar: string, label_en: string, critical?: bool, requires_note?: bool}  $item
     */
    private function createResultRow(FranchiseVisit $visit, array $item, string $groupId, string $listId): void
    {
        $exists = FranchiseVisitResult::query()
            ->where('visit_id', $visit->id)
            ->where('item_key', $item['key'])
            ->exists();
        if ($exists) {
            return;
        }

        $sort = (int) FranchiseVisitResult::query()->where('visit_id', $visit->id)->max('sort_order');

        FranchiseVisitResult::query()->create([
            'visit_id' => $visit->id,
            'item_key' => $item['key'],
            'group_id' => $groupId,
            'list_id' => $listId,
            'label_ar' => $item['label_ar'],
            'label_en' => $item['label_en'],
            'is_critical' => (bool) ($item['critical'] ?? false),
            'requires_note' => (bool) ($item['requires_note'] ?? false),
            'sort_order' => $sort + 1,
            'result' => null,
            'notes' => null,
        ]);
    }

    /**
     * @param  list<array{label_ar?: mixed, label_en?: mixed, is_critical?: mixed, requires_note?: mixed, critical?: mixed}>  $items
     * @return list<array{label_ar: string, label_en: string, is_critical: bool, requires_note: bool}>
     */
    private function normalizeCustomItems(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $labelAr = trim((string) ($item['label_ar'] ?? ''));
            if (mb_strlen($labelAr) < 3) {
                continue;
            }
            $labelEn = trim((string) ($item['label_en'] ?? ''));
            $out[] = [
                'label_ar' => mb_substr($labelAr, 0, 400),
                'label_en' => mb_substr($labelEn !== '' ? $labelEn : $labelAr, 0, 400),
                'is_critical' => (bool) ($item['is_critical'] ?? $item['critical'] ?? false),
                'requires_note' => (bool) ($item['requires_note'] ?? false),
            ];
            if (count($out) >= 40) {
                break;
            }
        }

        return $out;
    }

    private function assertEditable(FranchiseVisit $visit): void
    {
        if (! $visit->isEditable()) {
            throw new RuntimeException(__('franchise::lang.visit_locked'));
        }
    }

    private function nextReference(string $kind = FranchiseVisitKinds::EVALUATION): string
    {
        $date = now()->format('Ymd');
        $prefix = $kind === FranchiseVisitKinds::OPS ? 'FO' : 'FV';
        $seq = FranchiseVisit::query()
            ->whereDate('created_at', now()->toDateString())
            ->where('kind', $kind)
            ->count() + 1;

        return sprintf('%s-%s-%04d', $prefix, $date, $seq);
    }
}
