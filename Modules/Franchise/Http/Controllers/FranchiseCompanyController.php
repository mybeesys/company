<?php

namespace Modules\Franchise\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Models\AccountingAccount;
use Modules\Employee\Models\Employee;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Services\FranchiseAuditLogger;
use Modules\Franchise\Services\FranchiseHubService;
use Modules\Franchise\Services\FranchiseIdentityLinker;
use Modules\Franchise\Support\FranchiseAccess;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchisePermissions;
use Yajra\DataTables\Facades\DataTables;

class FranchiseCompanyController extends Controller
{
    public function index(Request $request)
    {
        if (! $request->ajax()) {
            $tabs = app(FranchiseHubService::class)->visibleTabs();
            if ($tabs === []) {
                abort(403, __('employee::responses.permission_denied'));
            }
            if (! FranchiseAccess::can(FranchisePermissions::for('Companies', 'show'))) {
                $first = $tabs[0] ?? null;
                if (is_array($first) && ! empty($first['route'])) {
                    return redirect()->route($first['route']);
                }
                abort(403, __('employee::responses.permission_denied'));
            }
        }

        if ($request->ajax()) {
            FranchiseAccess::authorize(FranchisePermissions::for('Companies', 'show'));

            $query = FranchiseCompanies::query();
            FranchiseDataAccess::constrainCompanyColumn($query, 'id');
            $pendingByCompany = \Modules\Franchise\Support\FranchisePendingApprovals::countsByFranchise();

            if ($request->view_type == 'new_no_contract') {
                $query->doesntHave('contracts');
            } elseif ($request->view_type == 'active_contracts') {
                $query->whereHas('contracts', function ($q) {
                    $q->where('end_date', '>=', now()->format('Y-m-d'));
                });
            } elseif ($request->view_type == 'expired_contracts') {
                $query->whereHas('contracts', function ($q) {
                    $q->where('end_date', '<', now()->format('Y-m-d'));
                })->whereDoesntHave('contracts', function ($q) {
                    $q->where('end_date', '>=', now()->format('Y-m-d'));
                });
            }

            return Datatables::of($query)
                ->addColumn('actions', function ($row) use ($pendingByCompany) {
                    $actions = '<a href="#" class="btn btn-sm btn-light btn-flex btn-center btn-active-light-primary" data-kt-menu-trigger="click" data-kt-menu-placement="bottom-end">'
                        .__('franchise::lang.actions').
                        '<i class="ki-outline ki-down fs-5 ms-1"></i></a>';

                    $actions .= '<div class="menu menu-sub menu-sub-dropdown menu-column menu-rounded menu-gray-600 menu-state-bg-light-primary fw-semibold fs-7 w-225px py-4" data-kt-menu="true">';

                    $actions .= '<div class="menu-item px-3">
                    <a href="'.e(route('franchise.companies.show', $row->id)).'" class="menu-link px-3">
                        <i class="ki-outline ki-eye fs-4 me-2"></i> '.__('franchise::lang.view').'
                    </a>
                </div>';

                    if (FranchiseAccess::can(FranchisePermissions::for('Companies', 'update'))) {
                        $actions .= '<div class="menu-item px-3">
                    <a href="'.e(route('franchise.companies.edit', $row->id)).'" class="menu-link px-3">
                        <i class="ki-outline ki-pencil fs-4 me-2"></i> '.__('franchise::lang.edit').'
                    </a>
                </div>';
                    }

                    $jumpLinks = [];
                    if (FranchiseAccess::can(FranchisePermissions::for('Branches', 'show'))) {
                        $jumpLinks[] = '<div class="menu-item px-3">
                    <a href="'.e(route('franchise.branches.index', ['franchise_id' => $row->id])).'" class="menu-link px-3">
                        <i class="ki-outline ki-geolocation fs-4 me-2"></i> '.__('franchise::lang.goto_company_branches').'
                    </a>
                </div>';
                    }
                    if (! FranchiseDataAccess::isFranchisee() && FranchiseAccess::can(FranchisePermissions::for('Products', 'show'))) {
                        $pendingCount = (int) ($pendingByCompany[$row->id] ?? 0);
                        $pendingBadge = $pendingCount > 0
                            ? ' <span class="badge badge-circle badge-danger ms-2">'.($pendingCount > 99 ? '99+' : $pendingCount).'</span>'
                            : '';
                        $jumpLinks[] = '<div class="menu-item px-3">
                    <a href="'.e(route('franchise.products.index', ['franchise_id' => $row->id, 'tab' => 'approvals'])).'" class="menu-link px-3 d-flex align-items-center">
                        <i class="ki-outline ki-verify fs-4 me-2"></i> '.__('franchise::lang.goto_company_requests').$pendingBadge.'
                    </a>
                </div>';
                        $jumpLinks[] = '<div class="menu-item px-3">
                    <a href="'.e(route('franchise.products.index', ['franchise_id' => $row->id])).'" class="menu-link px-3">
                        <i class="ki-outline ki-abstract-26 fs-4 me-2"></i> '.__('franchise::lang.goto_company_catalog').'
                    </a>
                </div>';
                    }
                    if (FranchiseAccess::can(FranchisePermissions::for('Visits', 'show'))) {
                        $jumpLinks[] = '<div class="menu-item px-3">
                    <a href="'.e(route('franchise.visits.index', ['franchise_id' => $row->id])).'" class="menu-link px-3">
                        <i class="ki-outline ki-clipboard fs-4 me-2"></i> '.__('franchise::lang.goto_company_visits').'
                    </a>
                </div>';
                    }
                    if (FranchiseAccess::can(FranchisePermissions::for('OpsVisits', 'show'))) {
                        $jumpLinks[] = '<div class="menu-item px-3">
                    <a href="'.e(route('franchise.ops-visits.index', ['franchise_id' => $row->id])).'" class="menu-link px-3">
                        <i class="ki-outline ki-geolocation fs-4 me-2"></i> '.__('franchise::lang.goto_company_ops_visits').'
                    </a>
                </div>';
                    }

                    if ($jumpLinks !== []) {
                        $actions .= '<div class="separator my-2 opacity-75"></div>'.implode('', $jumpLinks);
                    }

                    if (FranchiseAccess::can(FranchisePermissions::for('Companies', 'delete'))) {
                        $actions .= '<div class="separator mt-3 opacity-75"></div>';

                        $actions .= '<div class="menu-item px-3">
                    <a href="javascript:void(0)" onclick="deleteCompany('.$row->id.', \''.$row->name_ar.'\')" class="menu-link px-3 text-danger">
                        <i class="ki-outline ki-trash fs-4 me-2 text-danger"></i> '.__('franchise::lang.delete').'
                    </a>
                </div>';
                    }

                    $actions .= '</div>';

                    return $actions;
                })
                ->editColumn('city', function ($row) {
                    return __('franchise::lang.cities.'.$row->city);
                })
                ->editColumn('status_label', function ($row) {
                    if ($row->contracts()->count() == 0) {
                        return '<span class="badge badge-light-warning">'.__('franchise::lang.new_no_contract').'</span>';
                    }

                    return $row->contracts()->where('end_date', '>=', now())->exists()
                        ? '<span class="badge badge-light-success">'.__('franchise::lang.active_contracts').'</span>'
                        : '<span class="badge badge-light-danger">'.__('franchise::lang.expired_contracts').'</span>';
                })
                ->rawColumns(['actions', 'status_label'])
                ->make(true);
        }

        return view('franchise::companies.index');
    }

    public function create()
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Companies', 'create'));
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');

        return view('franchise::companies.form', [
            'mode' => 'create',
            'company' => new FranchiseCompanies,
            'accounts' => $this->accountsForSelect(),
        ]);
    }

    public function edit($id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Companies', 'update'));

        $company = FranchiseCompanies::findOrFail($id);
        FranchiseDataAccess::assertCanAccessCompany((int) $company->id);
        if (FranchiseDataAccess::isFranchisee()) {
            abort(403, __('franchise::lang.fee_grantor_only'));
        }

        return view('franchise::companies.form', [
            'mode' => 'edit',
            'company' => $company,
            'accounts' => $this->accountsForSelect(),
        ]);
    }

    public function store(Request $request)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');

        $data = $request->validate([
            'name_ar' => 'required|string',
            'name_en' => 'required|string',
            'city' => 'required',
            'street' => 'nullable',
            'national_address' => 'nullable',
            'vat_no' => 'required|unique:franchise_companies,vat_no',
            'mobile' => 'required',
            'tel' => 'nullable',
            'email' => 'required|email|unique:franchise_companies,email',
            'account' => 'required',
            'product_permission' => 'required|in:absolute,request,denied',
        ]);

        $company = DB::transaction(function () use ($data, $request) {
            $company = FranchiseCompanies::create($data);

            app(FranchiseIdentityLinker::class)->ensureLinked($company, [
                'name' => $request->name_ar,
                'phone_number' => $request->tel,
                'mobile_number' => $request->mobile,
                'email' => $request->email,
                'tax_number' => $request->vat_no,
                'account_id' => $request->account,
            ]);

            app(FranchiseAuditLogger::class)->record(
                entityType: 'franchise_companies',
                event: FranchiseAuditEvents::CREATED,
                entityId: $company->id,
                newValues: $company->fresh()->only([
                    'name_ar', 'name_en', 'vat_no', 'email', 'product_permission',
                    'customer_contact_id', 'supplier_contact_id',
                ]),
                franchiseId: $company->id,
            );

            return $company;
        });

        $fresh = $company->fresh();
        $message = __('franchise::lang.added_successfully');
        $redirect = route('franchise.companies.show', $fresh->id);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'id' => $fresh->id,
                'customer_contact_id' => $fresh->customer_contact_id,
                'supplier_contact_id' => $fresh->supplier_contact_id,
                'redirect' => $redirect,
            ]);
        }

        return redirect($redirect)->with('success', $message);
    }

    public function show($id)
    {
        $company = FranchiseCompanies::with([
            'contracts' => fn ($q) => $q->orderByDesc('id'),
            'contracts.feeRules' => fn ($q) => $q->where('is_active', true)->orderBy('fee_type'),
            'customerContact',
            'supplierContact',
        ])->findOrFail($id);
        FranchiseDataAccess::assertCanAccessCompany((int) $company->id);
        if (request()->ajax()) {
            return response()->json($company);
        }

        return view('franchise::companies.show', compact('company'));
    }

    public function update(Request $request, $id)
    {
        $company = FranchiseCompanies::findOrFail($id);
        FranchiseDataAccess::assertCanAccessCompany((int) $company->id);
        // Franchisee must not change product_permission / identity links of the company.
        if (FranchiseDataAccess::isFranchisee()) {
            abort(403, __('franchise::lang.fee_grantor_only'));
        }
        $request->validate([
            'name_ar' => 'required|string',
            'name_en' => 'required|string',
            'city' => 'required',
            'street' => 'nullable',
            'national_address' => 'nullable',
            'vat_no' => 'required|unique:franchise_companies,vat_no,'.$id,
            'mobile' => 'required',
            'tel' => 'nullable',
            'email' => 'required|email|unique:franchise_companies,email,'.$id,
            'account' => 'required',
            'product_permission' => 'required|in:absolute,request,denied',
        ]);

        $tracked = [
            'name_ar', 'name_en', 'vat_no', 'email', 'mobile', 'tel', 'city', 'street',
            'national_address', 'account', 'product_permission',
            'customer_contact_id', 'supplier_contact_id',
        ];
        $before = $company->only($tracked);

        DB::transaction(function () use ($company, $request, $before, $tracked) {
            $company->update($request->only([
                'name_ar', 'name_en', 'vat_no', 'email', 'mobile', 'tel', 'city', 'street',
                'national_address', 'account', 'product_permission',
            ]));

            if ($request->filled('customer_contact_id') || $request->filled('supplier_contact_id')) {
                if ($request->filled('customer_contact_id')) {
                    $company->customer_contact_id = (int) $request->customer_contact_id;
                }
                if ($request->filled('supplier_contact_id')) {
                    $company->supplier_contact_id = (int) $request->supplier_contact_id;
                }
                $company->save();
            } elseif (! $company->customer_contact_id || ! $company->supplier_contact_id) {
                app(FranchiseIdentityLinker::class)->ensureLinked($company);
            }

            $after = $company->fresh()->only($tracked);
            [$old, $new] = FranchiseAuditLogger::changedOnly($before, $after);
            if ($old !== []) {
                app(FranchiseAuditLogger::class)->record(
                    entityType: 'franchise_companies',
                    event: FranchiseAuditEvents::UPDATED,
                    entityId: $company->id,
                    oldValues: $old,
                    newValues: $new,
                    franchiseId: $company->id,
                );
            }
        });

        $message = __('franchise::lang.save');
        $redirect = route('franchise.companies.show', $company->id);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'redirect' => $redirect,
            ]);
        }

        return redirect($redirect)->with('success', $message);
    }

    /**
     * @return \Illuminate\Support\Collection<int, AccountingAccount>
     */
    private function accountsForSelect()
    {
        return AccountingAccount::query()
            ->where('status', 'active')
            ->orderBy('name_ar')
            ->get(['id', 'name_ar', 'gl_code']);
    }

    public function destroy($id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Companies', 'delete'));
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');

        $company = FranchiseCompanies::withCount(['branches', 'contracts'])->findOrFail($id);

        if ((int) $company->branches_count > 0) {
            return response()->json([
                'success' => false,
                'message' => __('franchise::lang.cannot_delete_company_with_branches'),
            ], 422);
        }

        DB::transaction(function () use ($company) {
            app(FranchiseAuditLogger::class)->record(
                entityType: 'franchise_companies',
                event: FranchiseAuditEvents::DELETED,
                entityId: $company->id,
                oldValues: $company->only([
                    'name_ar', 'name_en', 'vat_no', 'email', 'product_permission',
                    'customer_contact_id', 'supplier_contact_id',
                ]),
                franchiseId: $company->id,
            );

            Employee::where('franchise_id', $company->id)->update(['franchise_id' => null]);
            $company->contracts()->delete();
            $company->delete();
        });

        return response()->json([
            'success' => true,
            'message' => __('franchise::lang.deleted_successfully'),
        ]);
    }
}
