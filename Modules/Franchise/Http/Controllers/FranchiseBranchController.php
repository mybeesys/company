<?php

namespace Modules\Franchise\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Services\FranchiseAuditLogger;
use Modules\Franchise\Support\FranchiseAccess;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchisePermissions;
use Yajra\DataTables\Facades\DataTables;

class FranchiseBranchController extends Controller
{
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $query = Establishment::withoutGlobalScope('excludeFranchise')
                ->where('is_franchise', 1)
                ->whereNotNull('franchise_id')
                ->with('franchise');

            // Defense-in-depth: franchisee only sees own branches even if permission leaked.
            FranchiseDataAccess::constrainCompanyColumn($query, 'franchise_id');

            if ($request->filled('franchise_id')) {
                $query->where('franchise_id', (int) $request->franchise_id);
            }

            return Datatables::of($query)
                ->addColumn('franchise_name', function ($row) {
                    return $row->franchise ? $row->franchise->name_ar : '-';
                })
                ->addColumn('location_info', function ($row) {
                    return $row->city.($row->region ? ' / '.$row->region : '');
                })
                ->addColumn('status_label', function ($row) {
                    $active = __('franchise::lang.active') ?? 'مفعل';
                    $inactive = __('franchise::lang.inactive') ?? 'غير مفعل';

                    return $row->is_active ?
                        '<span class="badge badge-light-success">'.$active.'</span>' :
                        '<span class="badge badge-light-danger">'.$inactive.'</span>';
                })
                ->addColumn('actions', function ($row) {
                    $actions = '<div class="d-flex justify-content-end">';
                    if (FranchiseAccess::can(FranchisePermissions::for('Branches', 'update'))) {
                        $actions .= '
                        <a href="'.route('franchise.branches.edit', $row->id).'" class="btn btn-icon btn-bg-light btn-active-color-primary btn-sm me-1">
                            <i class="ki-outline ki-pencil fs-2"></i>
                        </a>';
                    }
                    if (FranchiseAccess::can(FranchisePermissions::for('Branches', 'delete'))) {
                        $actions .= '
                        <button type="button" onclick="deleteBranch('.$row->id.')" class="btn btn-icon btn-bg-light btn-active-color-danger btn-sm">
                            <i class="ki-outline ki-trash fs-2"></i>
                        </button>';
                    }
                    $actions .= '</div>';

                    return $actions;
                })
                ->rawColumns(['status_label', 'actions'])
                ->make(true);
        }

        $filterFranchiseId = $request->integer('franchise_id') ?: null;
        $filterFranchise = $filterFranchiseId
            ? FranchiseCompanies::query()->find($filterFranchiseId)
            : null;

        return view('franchise::branches.index', [
            'canCreate' => FranchiseAccess::can(FranchisePermissions::for('Branches', 'create')),
            'eligibleCount' => count($this->eligibleFranchisesForCreate()),
            'filterFranchiseId' => $filterFranchise?->id,
            'filterFranchiseName' => $filterFranchise
                ? (app()->getLocale() === 'ar' ? $filterFranchise->name_ar : ($filterFranchise->name_en ?: $filterFranchise->name_ar))
                : null,
        ]);
    }

    public function create(Request $request)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Branches', 'create'));

        $franchises = $this->eligibleFranchisesForCreate();

        return view('franchise::branches.form', [
            'mode' => 'create',
            'branch' => new Establishment,
            'franchises' => $franchises,
            'ownedFranchise' => null,
            'preselectFranchiseId' => $request->integer('franchise_id') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'franchise_id' => 'required',
            'code' => 'required|unique:est_establishments,code',
            'name' => 'required',
            'name_en' => 'required',
            'city' => 'required',
            'region' => 'nullable|string',
            'address' => 'nullable|string',
            'contact_details' => 'nullable|string',
            'theme' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $franchiseId = (int) $request->franchise_id;
        FranchiseDataAccess::assertCanAccessCompany($franchiseId);

        $company = FranchiseCompanies::with('activeContract')->findOrFail($franchiseId);
        $activeContract = $company->activeContract;

        if (! $activeContract) {
            return $this->failResponse($request, __('franchise::lang.branch_no_active_contract'), 422);
        }

        $currentBranchesCount = $company->branches()->count();

        if ($currentBranchesCount >= $activeContract->unite_no) {
            return $this->failResponse($request, __('franchise::lang.branch_quota_reached'), 422);
        }

        $data = $request->only([
            'code', 'name', 'name_en', 'city', 'region', 'address', 'contact_details', 'theme',
        ]);
        $data['is_franchise'] = 1;
        $data['franchise_id'] = $franchiseId;
        $data['is_active'] = $request->boolean('is_active', true);
        $data['is_main'] = 0;

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        $branch = Establishment::create($data);

        app(FranchiseAuditLogger::class)->record(
            entityType: 'est_establishments',
            event: FranchiseAuditEvents::CREATED,
            entityId: (int) $branch->id,
            newValues: [
                'franchise_id' => $franchiseId,
                'code' => $branch->code,
                'name' => $branch->name,
                'unite_no_cap' => (int) $activeContract->unite_no,
                'branches_after' => $currentBranchesCount + 1,
            ],
            franchiseId: $franchiseId,
            establishmentId: (int) $branch->id,
        );

        return $this->okResponse(
            $request,
            __('franchise::lang.added_successfully'),
            route('franchise.branches.index'),
            ['id' => $branch->id]
        );
    }

    public function edit(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Branches', 'update'));

        $branch = Establishment::withoutGlobalScope('excludeFranchise')->findOrFail($id);
        FranchiseDataAccess::assertCanAccessFranchiseBranch($branch);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json($branch);
        }

        $company = FranchiseCompanies::with('activeContract')->find($branch->franchise_id);
        $owned = $company ? $this->franchiseMeta($company, includeFull: true) : null;

        return view('franchise::branches.form', [
            'mode' => 'edit',
            'branch' => $branch,
            'franchises' => [],
            'ownedFranchise' => $owned,
            'preselectFranchiseId' => null,
        ]);
    }

    public function update(Request $request, $id)
    {
        $branch = Establishment::withoutGlobalScope('excludeFranchise')->findOrFail($id);
        FranchiseDataAccess::assertCanAccessFranchiseBranch($branch);

        $request->validate([
            'code' => 'required|unique:est_establishments,code,'.$id,
            'name' => 'required',
            'name_en' => 'required',
            'city' => 'required',
            'region' => 'nullable|string',
            'address' => 'nullable|string',
            'contact_details' => 'nullable|string',
            'theme' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $before = $branch->only(['code', 'name', 'name_en', 'city', 'region', 'address', 'contact_details', 'theme', 'is_active', 'franchise_id']);
        $data = $request->only([
            'code', 'name', 'name_en', 'city', 'region', 'address', 'contact_details', 'theme',
        ]);
        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }
        // Ownership is immutable after create — prevents cross-franchise reassignment.
        unset($data['franchise_id'], $data['is_franchise']);

        if ($request->hasFile('logo')) {
            if ($branch->logo) {
                Storage::disk('public')->delete($branch->logo);
            }
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        $branch->update($data);

        $after = $branch->fresh()->only(['code', 'name', 'name_en', 'city', 'region', 'address', 'contact_details', 'theme', 'is_active', 'franchise_id']);
        [$old, $new] = FranchiseAuditLogger::changedOnly($before, $after);
        if ($old !== []) {
            app(FranchiseAuditLogger::class)->record(
                entityType: 'est_establishments',
                event: FranchiseAuditEvents::UPDATED,
                entityId: (int) $branch->id,
                oldValues: $old,
                newValues: $new,
                franchiseId: (int) $branch->franchise_id,
                establishmentId: (int) $branch->id,
            );
        }

        return $this->okResponse(
            $request,
            __('franchise::lang.save'),
            route('franchise.branches.index')
        );
    }

    public function destroy($id)
    {
        $branch = Establishment::withoutGlobalScope('excludeFranchise')->findOrFail($id);
        FranchiseDataAccess::assertCanAccessFranchiseBranch($branch);

        app(FranchiseAuditLogger::class)->record(
            entityType: 'est_establishments',
            event: FranchiseAuditEvents::DELETED,
            entityId: (int) $branch->id,
            oldValues: $branch->only(['code', 'name', 'name_en', 'city', 'franchise_id', 'is_active']),
            franchiseId: (int) $branch->franchise_id,
            establishmentId: (int) $branch->id,
        );

        $branch->delete();

        return response()->json([
            'success' => true,
            'message' => __('franchise::lang.deleted_successfully'),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eligibleFranchisesForCreate(): array
    {
        return FranchiseCompanies::query()
            ->whereHas('activeContract')
            ->when(FranchiseDataAccess::isFranchisee(), function ($q) {
                FranchiseDataAccess::constrainCompanyColumn($q, 'id');
            })
            ->with('activeContract')
            ->withCount('branches')
            ->orderBy('name_ar')
            ->get()
            ->filter(function (FranchiseCompanies $company) {
                $activeContract = $company->activeContract;

                return $activeContract && (int) $company->branches_count < (int) $activeContract->unite_no;
            })
            ->map(fn (FranchiseCompanies $company) => $this->franchiseMeta($company))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function franchiseMeta(FranchiseCompanies $company, bool $includeFull = false): array
    {
        $activeContract = $company->relationLoaded('activeContract')
            ? $company->activeContract
            : $company->activeContract()->first();

        $uniteNo = (int) ($activeContract->unite_no ?? 0);
        $branchesCount = array_key_exists('branches_count', $company->getAttributes())
            ? (int) $company->branches_count
            : (int) $company->branches()->count();

        $cityKey = (string) ($company->city ?? '');
        $cityLabel = $cityKey !== ''
            ? (__('franchise::lang.cities.'.$cityKey) !== 'franchise::lang.cities.'.$cityKey
                ? __('franchise::lang.cities.'.$cityKey)
                : $cityKey)
            : '';

        $meta = [
            'id' => (int) $company->id,
            'name_ar' => $company->name_ar,
            'name_en' => $company->name_en,
            'city' => $cityKey,
            'city_label' => $cityLabel,
            'unite_no' => $uniteNo,
            'branches_count' => $branchesCount,
            'remaining' => max(0, $uniteNo - $branchesCount),
        ];

        if ($includeFull && $uniteNo > 0 && $branchesCount >= $uniteNo) {
            // Edit still shows quota even when full (existing branch).
            $meta['remaining'] = 0;
        }

        return $meta;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    private function okResponse(Request $request, string $message, string $redirectUrl, array $extra = [])
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(array_merge([
                'success' => true,
                'message' => $message,
                'redirect' => $redirectUrl,
            ], $extra));
        }

        return redirect($redirectUrl)->with('success', $message);
    }

    /**
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    private function failResponse(Request $request, string $message, int $status = 422)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => $message], $status);
        }

        return back()->withInput()->with('error', $message);
    }
}
