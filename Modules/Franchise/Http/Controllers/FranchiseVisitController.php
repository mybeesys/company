<?php

namespace Modules\Franchise\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Models\FranchiseVisit;
use Modules\Franchise\Services\FranchiseVisitService;
use Modules\Franchise\Support\FranchiseAccess;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchiseOpsAccess;
use Modules\Franchise\Support\FranchisePermissions;
use Modules\Franchise\Support\FranchiseVisitChecklistCatalog;
use Modules\Franchise\Support\FranchiseVisitKinds;
use Modules\Franchise\Support\FranchiseVisitStatuses;
use RuntimeException;

class FranchiseVisitController extends Controller
{
    public function __construct(
        protected readonly FranchiseVisitService $visits,
    ) {}

    public function index(Request $request)
    {
        $this->authorizeShow();

        $query = FranchiseVisit::query()
            ->with(['company', 'establishment', 'supervisor'])
            ->where('kind', $this->visitKind())
            ->latest('id');

        $assignee = $this->isOpsAssignee();
        if (FranchiseDataAccess::isFranchisee()) {
            $query->where('franchise_company_id', (int) auth()->user()->franchise_id);
            if (! $assignee) {
                $query->whereIn('status', [FranchiseVisitStatuses::SUBMITTED, FranchiseVisitStatuses::APPROVED]);
            }
        } elseif ($request->filled('franchise_id')) {
            $query->where('franchise_company_id', (int) $request->franchise_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $filterFranchiseId = $request->integer('franchise_id') ?: null;
        if (FranchiseDataAccess::isFranchisee()) {
            $filterFranchiseId = (int) auth()->user()->franchise_id;
        }
        $filterFranchise = $filterFranchiseId
            ? FranchiseCompanies::query()->find($filterFranchiseId)
            : null;

        return view('franchise::visits.index', $this->withVisitUi(array_merge([
            'visits' => $query->paginate(20)->withQueryString(),
            'canCreate' => $this->canStartVisit(),
            'filterFranchiseId' => $filterFranchise?->id,
            'filterFranchiseName' => $filterFranchise?->name_ar,
            'isFranchisee' => FranchiseDataAccess::isFranchisee(),
            'statusFilter' => (string) $request->get('status', ''),
            'canAssign' => false,
            'assignments' => collect(),
        ], $this->indexExtras($request, $filterFranchiseId))));
    }

    public function create(Request $request)
    {
        $this->authorizeWrite('create');

        $companies = $this->selectableCompanies();
        $prefillCompany = $request->integer('franchise_id') ?: null;
        if (FranchiseDataAccess::isFranchisee()) {
            $prefillCompany = (int) auth()->user()->franchise_id;
        }
        $prefillBranch = $request->integer('establishment_id') ?: null;
        $openItems = $prefillBranch
            ? $this->visits->openFollowUps($prefillBranch, null, $this->visitKind())
            : [];

        $lockedCompany = $prefillCompany
            ? $companies->firstWhere('id', $prefillCompany)
            : $companies->first();

        return view('franchise::visits.create', $this->withVisitUi([
            'companies' => $companies,
            'prefillCompany' => $prefillCompany,
            'prefillBranch' => $prefillBranch,
            'openItems' => $openItems,
            'isFranchisee' => FranchiseDataAccess::isFranchisee(),
            'lockedCompanyName' => $lockedCompany?->name_ar,
        ]));
    }

    public function store(Request $request)
    {
        $this->authorizeWrite('create');

        $data = $request->validate([
            'franchise_company_id' => 'required|integer',
            'establishment_id' => 'required|integer',
        ]);

        $companyId = (int) $data['franchise_company_id'];
        if (FranchiseDataAccess::isFranchisee()) {
            $companyId = (int) auth()->user()->franchise_id;
        }
        $this->assertCanWriteCompany($companyId);

        $visit = $this->visits->start(
            $companyId,
            (int) $data['establishment_id'],
            null,
            $this->visitKind(),
        );

        return redirect()
            ->route($this->routeName('edit'), $visit->id)
            ->with('success', $this->visitKind() === FranchiseVisitKinds::OPS
                ? __('franchise::lang.ops_visit_started')
                : __('franchise::lang.visit_started'));
    }

    public function edit(int $id)
    {
        $visit = $this->loadVisit($id);
        $this->authorizeWrite('update', $visit);
        if (! $visit->isEditable()) {
            return redirect()->route($this->routeName('show'), $visit->id);
        }

        return view('franchise::visits.conduct', $this->conductPayload($visit, true));
    }

    public function storeCustomList(Request $request, int $id)
    {
        $visit = $this->loadVisit($id);
        $this->authorizeWrite('update', $visit);

        $data = $request->validate([
            'title_ar' => 'required|string|min:3|max:180',
            'title_en' => 'nullable|string|max:180',
            'save_to_library' => 'nullable|boolean',
            'items' => 'required|array|min:1|max:40',
            'items.*.label_ar' => 'required|string|min:3|max:400',
            'items.*.label_en' => 'nullable|string|max:400',
            'items.*.is_critical' => 'nullable|boolean',
            'items.*.requires_note' => 'nullable|boolean',
        ]);

        try {
            $this->visits->addCustomList(
                $visit,
                (string) $data['title_ar'],
                (string) ($data['title_en'] ?? ''),
                $data['items'],
                $request->boolean('save_to_library'),
            );
        } catch (RuntimeException $e) {
            return redirect()
                ->route($this->routeName('edit'), ['id' => $visit->id, 'tab' => 'custom'])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route($this->routeName('edit'), ['id' => $visit->id, 'tab' => 'custom'])
            ->with('success', __('franchise::lang.visit_custom_list_added'));
    }

    public function applyCustomList(Request $request, int $id)
    {
        $visit = $this->loadVisit($id);
        $this->authorizeWrite('update', $visit);

        $data = $request->validate([
            'library_id' => 'required|integer|min:1',
        ]);

        try {
            $this->visits->applyLibraryList($visit, (int) $data['library_id']);
        } catch (RuntimeException $e) {
            return redirect()
                ->route($this->routeName('edit'), ['id' => $visit->id, 'tab' => 'custom'])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route($this->routeName('edit'), ['id' => $visit->id, 'tab' => 'custom'])
            ->with('success', __('franchise::lang.visit_custom_list_applied'));
    }

    public function storeCustomItem(Request $request, int $id, string $listId)
    {
        $visit = $this->loadVisit($id);
        $this->authorizeWrite('update', $visit);

        $data = $request->validate([
            'label_ar' => 'required|string|min:3|max:400',
            'label_en' => 'nullable|string|max:400',
            'is_critical' => 'nullable|boolean',
            'requires_note' => 'nullable|boolean',
            'save_to_library' => 'nullable|boolean',
        ]);

        $located = FranchiseVisitChecklistCatalog::findList($visit->template_snapshot, $listId);
        $tab = $located['group_id'] ?? FranchiseVisitChecklistCatalog::CUSTOM_GROUP_ID;

        try {
            $this->visits->addCustomItem(
                $visit,
                $listId,
                $data,
                $request->boolean('save_to_library', true),
            );
        } catch (RuntimeException $e) {
            return redirect()
                ->route($this->routeName('edit'), ['id' => $visit->id, 'tab' => $tab])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route($this->routeName('edit'), ['id' => $visit->id, 'tab' => $tab])
            ->with('success', __('franchise::lang.visit_custom_item_added'));
    }

    public function destroyCustomList(int $id, string $listId)
    {
        $visit = $this->loadVisit($id);
        $this->authorizeWrite('update', $visit);

        try {
            $this->visits->removeCustomList($visit, $listId);
        } catch (RuntimeException $e) {
            return redirect()
                ->route($this->routeName('edit'), ['id' => $visit->id, 'tab' => 'custom'])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route($this->routeName('edit'), ['id' => $visit->id, 'tab' => FranchiseVisitChecklistCatalog::CUSTOM_GROUP_ID])
            ->with('success', __('franchise::lang.visit_custom_list_removed'));
    }

    public function destroyCustomItem(Request $request, int $id, string $itemKey)
    {
        $visit = $this->loadVisit($id);
        $this->authorizeWrite('update', $visit);

        $tab = (string) $request->input('tab', FranchiseVisitChecklistCatalog::CUSTOM_GROUP_ID);

        try {
            $this->visits->removeCustomItem($visit, $itemKey);
        } catch (RuntimeException $e) {
            return redirect()
                ->route($this->routeName('edit'), ['id' => $visit->id, 'tab' => $tab])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route($this->routeName('edit'), ['id' => $visit->id, 'tab' => $tab])
            ->with('success', __('franchise::lang.visit_custom_item_removed'));
    }

    public function update(Request $request, int $id)
    {
        $visit = $this->loadVisit($id);
        $this->authorizeWrite('update', $visit);

        $action = (string) $request->input('action', 'save');
        $answers = $this->answersFromRequest($request);
        $notes = $request->input('supervisor_notes');

        try {
            if ($action === 'submit') {
                $visit = $this->visits->submit($visit, $answers, is_string($notes) ? $notes : null);

                return redirect()
                    ->route($this->routeName('show'), $visit->id)
                    ->with('success', __('franchise::lang.visit_submitted'));
            }

            $this->visits->save($visit, $answers, is_string($notes) ? $notes : null);

            return redirect()
                ->route($this->routeName('edit'), $visit->id)
                ->with('success', __('franchise::lang.visit_saved'));
        } catch (RuntimeException $e) {
            return redirect()
                ->route($this->routeName('edit'), $visit->id)
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    public function show(int $id)
    {
        $this->authorizeShow();
        $visit = $this->loadVisit($id);

        $assignee = $this->isOpsAssignee((int) $visit->franchise_company_id);
        if (FranchiseDataAccess::isFranchisee()
            && ! $assignee
            && ! in_array($visit->status, [FranchiseVisitStatuses::SUBMITTED, FranchiseVisitStatuses::APPROVED], true)
        ) {
            abort(403, __('franchise::lang.visit_report_not_released'));
        }

        $payload = $this->conductPayload($visit);
        $results = $visit->results;
        $payload['issues'] = $results->filter(
            fn ($row) => in_array((string) $row->result, ['follow_up', 'unverified'], true)
        )->values();
        $payload['passed'] = $results->where('result', 'pass')->values();
        $payload['notApplicable'] = $results->where('result', 'na')->values();
        $payload['canApprove'] = FranchiseAccess::can(FranchisePermissions::for($this->permissionEntity(), 'update'))
            && ! FranchiseDataAccess::isFranchisee()
            && $visit->status === FranchiseVisitStatuses::SUBMITTED;
        $payload['isFranchisee'] = FranchiseDataAccess::isFranchisee();

        return view('franchise::visits.report', $payload);
    }

    public function approve(int $id)
    {
        $visit = $this->loadVisit($id);
        $this->authorizeWrite('update', $visit);
        $this->assertGrantor();

        try {
            $this->visits->approve($visit);
        } catch (RuntimeException $e) {
            return redirect()->route($this->routeName('show'), $id)->with('error', $e->getMessage());
        }

        return redirect()
            ->route($this->routeName('show'), $id)
            ->with('success', __('franchise::lang.visit_approved'));
    }

    public function destroy(int $id)
    {
        $visit = $this->loadVisit($id);
        $this->authorizeWrite('delete', $visit);

        try {
            $this->visits->cancel($visit);
        } catch (RuntimeException $e) {
            return redirect()->route($this->routeName('index'))->with('error', $e->getMessage());
        }

        return redirect()
            ->route($this->routeName('index'))
            ->with('success', __('franchise::lang.visit_cancelled'));
    }

    public function establishments(Request $request)
    {
        $this->authorizeShow();

        $companyId = FranchiseDataAccess::isFranchisee()
            ? (int) auth()->user()->franchise_id
            : (int) $request->get('franchise_company_id', 0);

        if ($companyId <= 0) {
            return response()->json(['data' => [], 'open_items' => []]);
        }

        FranchiseDataAccess::assertCanAccessCompany($companyId);

        $rows = Establishment::withoutGlobalScope('excludeFranchise')
            ->where('franchise_id', $companyId)
            ->where('is_franchise', 1)
            ->orderBy('id')
            ->get(['id', 'name', 'name_en', 'code', 'city']);

        $openItems = [];
        $establishmentId = (int) $request->get('establishment_id', 0);
        if ($establishmentId > 0) {
            $openItems = collect($this->visits->openFollowUps($establishmentId, null, $this->visitKind()))->map(fn ($row) => [
                'item_key' => $row->item_key,
                'label_ar' => $row->label_ar,
                'result' => $row->result,
                'notes' => $row->notes,
                'is_critical' => (bool) $row->is_critical,
            ])->values();
        }

        return response()->json(['data' => $rows, 'open_items' => $openItems]);
    }

    protected function visitKind(): string
    {
        return FranchiseVisitKinds::EVALUATION;
    }

    protected function permissionEntity(): string
    {
        return 'Visits';
    }

    protected function routePrefix(): string
    {
        return 'visits';
    }

    protected function routeName(string $action): string
    {
        return 'franchise.'.$this->routePrefix().'.'.$action;
    }

    protected function canCustomizeVisit(FranchiseVisit $visit): bool
    {
        return ! FranchiseDataAccess::isFranchisee();
    }

    /**
     * @return array<string, mixed>
     */
    protected function indexExtras(Request $request, ?int $filterFranchiseId): array
    {
        return [];
    }

    protected function loadVisit(int $id): FranchiseVisit
    {
        $visit = FranchiseVisit::query()
            ->with(['results', 'company', 'establishment', 'supervisor'])
            ->findOrFail($id);

        $kind = (string) ($visit->kind ?: FranchiseVisitKinds::EVALUATION);
        if ($kind !== $this->visitKind()) {
            abort(404);
        }

        FranchiseDataAccess::assertCanAccessCompany((int) $visit->franchise_company_id);
        FranchiseDataAccess::assertCanAccessEstablishment((int) $visit->establishment_id);

        return $visit;
    }

    /**
     * @return array<string, mixed>
     */
    protected function conductPayload(FranchiseVisit $visit, bool $editable = false): array
    {
        $answers = [];
        foreach ($visit->results as $row) {
            $answers[$row->item_key] = [
                'result' => $row->result,
                'notes' => $row->notes,
            ];
        }

        $canCustomize = $editable
            && $visit->isEditable()
            && $this->canCustomizeVisit($visit);

        return $this->withVisitUi([
            'visit' => $visit,
            'snapshot' => $visit->template_snapshot,
            'answers' => $answers,
            'openItems' => $this->visits->openFollowUps(
                (int) $visit->establishment_id,
                (int) $visit->id,
                $this->visitKind()
            ),
            'summary' => $visit->summary ?: $this->visits->summarize($visit),
            'locale' => app()->getLocale(),
            'canCustomize' => $canCustomize,
            'unusedLibraryLists' => $canCustomize ? $this->visits->unusedLibraryLists($visit) : [],
            'activeTab' => (string) request('tab', ''),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function withVisitUi(array $data): array
    {
        $base = 'franchise.'.$this->routePrefix();
        $isOps = $this->visitKind() === FranchiseVisitKinds::OPS;

        return array_merge([
            'visitRoutes' => [
                'index' => $base.'.index',
                'create' => $base.'.create',
                'store' => $base.'.store',
                'edit' => $base.'.edit',
                'update' => $base.'.update',
                'show' => $base.'.show',
                'approve' => $base.'.approve',
                'establishments' => $base.'.establishments',
                'custom-lists.store' => $base.'.custom-lists.store',
                'custom-lists.apply' => $base.'.custom-lists.apply',
                'custom-lists.destroy' => $base.'.custom-lists.destroy',
                'custom-items.store' => $base.'.custom-items.store',
                'custom-items.destroy' => $base.'.custom-items.destroy',
            ],
            'pageTitle' => $isOps ? __('franchise::lang.ops_visits_title') : __('franchise::lang.visits_title'),
            'listTitle' => $isOps ? __('franchise::lang.ops_visits_list_title') : __('franchise::lang.visits_list_title'),
            'startTitle' => $isOps ? __('franchise::lang.ops_visit_start') : __('franchise::lang.visit_start'),
            'startCta' => $isOps ? __('franchise::lang.ops_visit_start_cta') : __('franchise::lang.visit_start_cta'),
            'inspectTitle' => $isOps ? __('franchise::lang.ops_visit_inspect_title') : __('franchise::lang.visit_inspect_title'),
            'reportTitle' => $isOps ? __('franchise::lang.ops_visit_report_title') : __('franchise::lang.visit_report_title'),
            'visitKind' => $this->visitKind(),
        ], $data);
    }

    /**
     * @return array<string, array{result: string, notes: string}>
     */
    protected function answersFromRequest(Request $request): array
    {
        $raw = $request->input('items', []);
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $key => $row) {
            if (! is_array($row)) {
                continue;
            }
            $out[(string) $key] = [
                'result' => (string) ($row['result'] ?? ''),
                'notes' => (string) ($row['notes'] ?? ''),
            ];
        }

        return $out;
    }

    protected function authorizeShow(): void
    {
        FranchiseAccess::authorize(FranchisePermissions::for($this->permissionEntity(), 'show'));
    }

    protected function authorizeWrite(string $action, ?FranchiseVisit $visit = null): void
    {
        if ($this->visitKind() === FranchiseVisitKinds::OPS && $this->isOpsAssignee($visit?->franchise_company_id ? (int) $visit->franchise_company_id : null)) {
            $this->authorizeShow();

            return;
        }

        FranchiseAccess::authorize(FranchisePermissions::for($this->permissionEntity(), $action));
        $this->assertGrantor();
    }

    protected function canStartVisit(): bool
    {
        if ($this->visitKind() === FranchiseVisitKinds::OPS && $this->isOpsAssignee()) {
            return true;
        }

        return FranchiseAccess::can(FranchisePermissions::for($this->permissionEntity(), 'create'))
            && ! FranchiseDataAccess::isFranchisee();
    }

    protected function isOpsAssignee(?int $companyId = null): bool
    {
        if ($this->visitKind() !== FranchiseVisitKinds::OPS) {
            return false;
        }

        if ($companyId === null && FranchiseDataAccess::isFranchisee()) {
            $companyId = (int) auth()->user()->franchise_id;
        }

        return FranchiseOpsAccess::isAssignee(auth()->user(), $companyId);
    }

    protected function assertCanWriteCompany(int $companyId): void
    {
        FranchiseDataAccess::assertCanAccessCompany($companyId);
        if ($this->visitKind() === FranchiseVisitKinds::OPS && FranchiseDataAccess::isFranchisee()) {
            if (! FranchiseOpsAccess::isAssignee(auth()->user(), $companyId)) {
                abort(403, __('franchise::lang.ops_visit_assignee_only'));
            }
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, FranchiseCompanies>
     */
    protected function selectableCompanies()
    {
        $query = FranchiseCompanies::query()->orderBy('name_ar');
        if (FranchiseDataAccess::isFranchisee()) {
            $query->where('id', (int) auth()->user()->franchise_id);
        }

        return $query->get(['id', 'name_ar', 'name_en']);
    }

    protected function assertGrantor(): void
    {
        if (FranchiseDataAccess::isFranchisee()) {
            abort(403, __('franchise::lang.visit_grantor_only'));
        }
    }
}
