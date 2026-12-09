<?php

namespace Modules\Franchise\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Employee\Models\Employee;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Models\FranchiseContract;
use Modules\Franchise\Services\FranchiseAuditLogger;
use Modules\Franchise\Services\FranchiseDefaultBranchProvisioner;
use Modules\Franchise\Services\FranchiseFeeRuleSyncFromContract;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseContractFeeConfig;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchiseeRolePermissions;

class FranchiseContractController extends Controller
{
    public function create($companyId)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');

        $company = FranchiseCompanies::findOrFail($companyId);

        $hasActive = FranchiseContract::where('franchise_id', $company->id)
            ->where('status', 'active')
            ->exists();

        if ($hasActive) {
            return redirect()
                ->route('franchise.companies.show', $company->id)
                ->with('error', __('franchise::lang.active_contract_exists'));
        }

        return view('franchise::contracts.form', [
            'mode' => 'create',
            'company' => $company,
            'contract' => null,
            'fees' => [
                'royalty' => [
                    'enabled' => true,
                    'calc_method' => 'percentage',
                    'percentage' => null,
                    'scope' => 'per_establishment',
                ],
                'marketing' => [
                    'enabled' => false,
                    'calc_method' => 'percentage',
                    'scope' => 'per_establishment',
                ],
            ],
        ]);
    }

    public function store(Request $request)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');

        $request->validate([
            'franchise_id' => 'required',
            'contract_duration' => 'required|integer',
            'start_date' => 'required|date',
            'reality_fees' => 'nullable|numeric',
            'unite_no' => 'required|integer|min:1',
            'contract_file' => 'nullable|mimes:pdf,jpg,png',
            'fees' => 'nullable|array',
            'notes' => 'nullable|string',
        ]);

        $exists = FranchiseContract::where('franchise_id', $request->franchise_id)
            ->where('status', 'active')
            ->exists();

        if ($exists) {
            return $this->contractFailResponse($request, __('franchise::lang.active_contract_exists'), 422);
        }

        $franchise = FranchiseCompanies::findOrFail($request->franchise_id);
        $fees = FranchiseContractFeeConfig::normalize($request->input('fees'));

        $data = $request->only([
            'franchise_id',
            'contract_duration',
            'start_date',
            'reality_fees',
            'unite_no',
            'notes',
        ]);

        if (! isset($data['reality_fees']) || $data['reality_fees'] === null || $data['reality_fees'] === '') {
            $data['reality_fees'] = 0;
        }

        $legacy = FranchiseContractFeeConfig::legacyRealityFeesFrom($fees);
        if ($legacy !== null) {
            $data['reality_fees'] = $legacy;
        }

        $data['end_date'] = \Carbon\Carbon::parse($request->start_date)
            ->addMonths((int) $request->contract_duration);

        if ($request->hasFile('contract_file')) {
            $file = $request->file('contract_file');
            $fileName = time().'_'.$file->getClientOriginalName();
            $data['contract_file'] = $file->storeAs('franchise_contracts', $fileName, 'public');
        }

        $needsFranchiseAdmin = ! Employee::where('franchise_id', $franchise->id)->exists();
        $adminEmail = trim((string) ($franchise->email ?? ''));

        if ($needsFranchiseAdmin) {
            if ($adminEmail === '') {
                return $this->contractFailResponse($request, __('franchise::lang.franchise_admin_email_required'), 422);
            }

            $emailOwner = Employee::withTrashed()
                ->where('email', $adminEmail)
                ->first();

            // Email already used by another employee (HQ or different franchise).
            if ($emailOwner && (int) ($emailOwner->franchise_id ?? 0) !== (int) $franchise->id) {
                return $this->contractFailResponse(
                    $request,
                    __('franchise::lang.franchise_admin_email_taken', ['email' => $adminEmail]),
                    422
                );
            }
        }

        DB::transaction(function () use ($data, $franchise, $needsFranchiseAdmin, $adminEmail, $fees) {
            $contract = FranchiseContract::create($data);

            app(FranchiseAuditLogger::class)->record(
                entityType: 'franchise_contracts',
                event: FranchiseAuditEvents::CREATED,
                entityId: $contract->id,
                newValues: $contract->only([
                    'franchise_id', 'contract_duration', 'start_date', 'end_date',
                    'reality_fees', 'unite_no', 'status', 'notes',
                ]),
                franchiseId: (int) $franchise->id,
                contractId: $contract->id,
                effectiveAt: $contract->start_date,
            );

            if ($fees !== []) {
                app(FranchiseFeeRuleSyncFromContract::class)->sync($contract, $fees);
            }

            if ($needsFranchiseAdmin) {
                $this->provisionFranchiseAdmin($franchise, $adminEmail);
            }

            // First contract → ensure a usable default leaf branch for the franchisee.
            app(FranchiseDefaultBranchProvisioner::class)->ensure($franchise);
        });

        return $this->contractOkResponse(
            $request,
            __('franchise::lang.added_successfully'),
            route('franchise.companies.show', $franchise->id)
        );
    }

    /**
     * Create (or restore) the first franchisee admin for a company and attach the franchisee role.
     */
    protected function provisionFranchiseAdmin(FranchiseCompanies $franchise, string $adminEmail): void
    {
        $employee = Employee::withTrashed()
            ->where('email', $adminEmail)
            ->where('franchise_id', $franchise->id)
            ->first();

        if ($employee) {
            if ($employee->trashed()) {
                $employee->restore();
            }
            $employee->fill([
                'is_active' => 1,
                'ems_access' => 1,
            ])->save();
        } else {
            $employee = Employee::create([
                'name' => $franchise->name_ar,
                'name_en' => $franchise->name_en,
                'last_name' => 'Admin',
                'email' => $adminEmail,
                'user_name' => $adminEmail,
                'phone_number' => $franchise->tel,
                'password' => bcrypt('123456789'),
                'franchise_id' => $franchise->id,
                'employment_start_date' => now()->format('Y-m-d'),
                'created_by' => auth()->user()->id ?? null,
                'is_active' => 1,
                'ems_access' => 1,
            ]);
        }

        $roleModel = FranchiseeRolePermissions::syncRolePermissions();
        $roleId = (int) $roleModel->id;

        $roleAlreadyAssigned = DB::table('emp_employee_establishments_roles')
            ->where('employee_id', $employee->id)
            ->where('role_id', $roleId)
            ->exists();

        if (! $roleAlreadyAssigned) {
            DB::table('emp_employee_establishments_roles')->insert([
                'employee_id' => $employee->id,
                'role_id' => $roleId,
                'establishment_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        app(FranchiseAuditLogger::class)->record(
            entityType: 'franchisee_role',
            event: FranchiseAuditEvents::ROLE_SYNCED,
            entityId: $roleId,
            newValues: [
                'role' => FranchiseeRolePermissions::ROLE_NAME,
                'employee_id' => $employee->id,
                'franchise_id' => $franchise->id,
            ],
            franchiseId: (int) $franchise->id,
        );
    }

    public function destroy($id)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');
        $contract = FranchiseContract::findOrFail($id);

        app(FranchiseAuditLogger::class)->record(
            entityType: 'franchise_contracts',
            event: FranchiseAuditEvents::DELETED,
            entityId: $contract->id,
            oldValues: $contract->only([
                'franchise_id', 'contract_duration', 'start_date', 'end_date',
                'reality_fees', 'unite_no', 'status',
            ]),
            franchiseId: (int) $contract->franchise_id,
            contractId: $contract->id,
        );

        $contract->delete();

        return response()->json(['message' => __('franchise::lang.deleted_successfully')]);
    }

    public function edit(Request $request, $id)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');
        $contract = FranchiseContract::findOrFail($id);
        $fees = app(FranchiseFeeRuleSyncFromContract::class)->describeForContract($contract);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(array_merge($contract->toArray(), [
                'fees' => $fees,
            ]));
        }

        $company = FranchiseCompanies::findOrFail($contract->franchise_id);

        return view('franchise::contracts.form', [
            'mode' => 'edit',
            'company' => $company,
            'contract' => $contract,
            'fees' => $fees,
        ]);
    }

    public function update(Request $request, $id)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');

        $request->validate([
            'contract_duration' => 'required|integer',
            'start_date' => 'required|date',
            'reality_fees' => 'nullable|numeric',
            'unite_no' => 'required|integer|min:1',
            'contract_file' => 'nullable|mimes:pdf,jpg,png',
            'fees' => 'nullable|array',
            'notes' => 'nullable|string',
        ]);

        $contract = FranchiseContract::findOrFail($id);
        $fees = FranchiseContractFeeConfig::normalize($request->input('fees'));
        $tracked = [
            'contract_duration', 'start_date', 'end_date', 'reality_fees',
            'unite_no', 'notes', 'status', 'contract_file',
        ];
        $before = $contract->only($tracked);

        $data = $request->only([
            'contract_duration',
            'start_date',
            'reality_fees',
            'unite_no',
            'notes',
        ]);

        if (! isset($data['reality_fees']) || $data['reality_fees'] === null || $data['reality_fees'] === '') {
            $data['reality_fees'] = $contract->reality_fees ?? 0;
        }

        $legacy = FranchiseContractFeeConfig::legacyRealityFeesFrom($fees);
        if ($legacy !== null) {
            $data['reality_fees'] = $legacy;
        }

        $data['end_date'] = \Carbon\Carbon::parse($request->start_date)
            ->addMonths((int) $request->contract_duration);

        if ($request->hasFile('contract_file')) {
            if ($contract->contract_file && Storage::disk('public')->exists($contract->contract_file)) {
                Storage::disk('public')->delete($contract->contract_file);
            }

            $file = $request->file('contract_file');
            $fileName = time().'_'.$file->getClientOriginalName();
            $data['contract_file'] = $file->storeAs('franchise_contracts', $fileName, 'public');
        }

        DB::transaction(function () use ($contract, $data, $tracked, $before, $fees) {
            $contract->update($data);

            $after = $contract->fresh()->only($tracked);
            [$old, $new] = FranchiseAuditLogger::changedOnly($before, $after);
            if ($old !== []) {
                $event = isset($old['status'])
                    ? FranchiseAuditEvents::STATUS_CHANGED
                    : FranchiseAuditEvents::UPDATED;
                app(FranchiseAuditLogger::class)->record(
                    entityType: 'franchise_contracts',
                    event: $event,
                    entityId: $contract->id,
                    oldValues: $old,
                    newValues: $new,
                    franchiseId: (int) $contract->franchise_id,
                    contractId: $contract->id,
                    effectiveAt: $contract->start_date,
                );
            }

            if ($fees !== []) {
                app(FranchiseFeeRuleSyncFromContract::class)->sync($contract->fresh(), $fees);
            }
        });

        return $this->contractOkResponse(
            $request,
            __('franchise::lang.updated_successfully'),
            route('franchise.companies.show', $contract->franchise_id)
        );
    }

    /**
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    private function contractOkResponse(Request $request, string $message, string $redirectUrl)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => $message]);
        }

        return redirect($redirectUrl)->with('success', $message);
    }

    /**
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    private function contractFailResponse(Request $request, string $message, int $status = 422)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => $message], $status);
        }

        return back()->withInput()->with('error', $message);
    }

    public function extend(Request $request, $id)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');

        $request->validate([
            'extension_duration' => 'required|integer|min:1',
        ]);

        $contract = FranchiseContract::findOrFail($id);

        DB::transaction(function () use ($request, $contract) {
            $extensionMonths = (int) $request->extension_duration;
            $oldEndDate = $contract->end_date;
            $oldDuration = $contract->contract_duration;
            $newEndDate = Carbon::parse($oldEndDate)->addMonths($extensionMonths);

            DB::table('franchise_contract_extensions')->insert([
                'contract_id' => $contract->id,
                'added_months' => $extensionMonths,
                'old_end_date' => $oldEndDate,
                'new_end_date' => $newEndDate,
                'created_by' => auth()->user()->id ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $contract->contract_duration += $extensionMonths;
            $contract->end_date = $newEndDate;
            $contract->save();

            app(FranchiseFeeRuleSyncFromContract::class)->alignEffectiveTo($contract->fresh());

            app(FranchiseAuditLogger::class)->record(
                entityType: 'franchise_contracts',
                event: FranchiseAuditEvents::EXTENDED,
                entityId: $contract->id,
                oldValues: [
                    'end_date' => $oldEndDate,
                    'contract_duration' => $oldDuration,
                ],
                newValues: [
                    'end_date' => $newEndDate->format('Y-m-d'),
                    'contract_duration' => $contract->contract_duration,
                    'added_months' => $extensionMonths,
                ],
                franchiseId: (int) $contract->franchise_id,
                contractId: $contract->id,
                effectiveAt: $newEndDate,
            );
        });

        return response()->json(['message' => 'تم تمديد العقد وتسجيل العملية بنجاح']);
    }

    public function getExtensionHistory($id)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');
        $contract = FranchiseContract::findOrFail($id);

        $extensions = DB::table('franchise_contract_extensions')
            ->where('contract_id', $contract->id)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($extensions);
    }
}
