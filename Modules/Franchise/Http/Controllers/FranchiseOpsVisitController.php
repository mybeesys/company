<?php

namespace Modules\Franchise\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Employee\Models\Employee;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Models\FranchiseOpsAssignee;
use Modules\Franchise\Models\FranchiseVisit;
use Modules\Franchise\Support\FranchiseAccess;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchiseOpsAccess;
use Modules\Franchise\Support\FranchisePermissions;
use Modules\Franchise\Support\FranchiseVisitKinds;

class FranchiseOpsVisitController extends FranchiseVisitController
{
    protected function visitKind(): string
    {
        return FranchiseVisitKinds::OPS;
    }

    protected function permissionEntity(): string
    {
        return 'OpsVisits';
    }

    protected function routePrefix(): string
    {
        return 'ops-visits';
    }

    protected function canCustomizeVisit(FranchiseVisit $visit): bool
    {
        if (! FranchiseDataAccess::isFranchisee()) {
            return true;
        }

        return FranchiseOpsAccess::isAssignee(auth()->user(), (int) $visit->franchise_company_id);
    }

    /**
     * @return array<string, mixed>
     */
    protected function indexExtras(Request $request, ?int $filterFranchiseId): array
    {
        $canAssign = ! FranchiseDataAccess::isFranchisee()
            && FranchiseAccess::can(FranchisePermissions::for('OpsVisits', 'update'));

        $assignments = collect();
        if ($canAssign) {
            $assignments = FranchiseOpsAssignee::query()
                ->with(['company', 'employee'])
                ->orderByDesc('id')
                ->get();
        } elseif (FranchiseDataAccess::isFranchisee()) {
            $assignments = FranchiseOpsAssignee::query()
                ->with(['employee'])
                ->where('franchise_company_id', (int) auth()->user()->franchise_id)
                ->get();
        }

        return [
            'canAssign' => $canAssign,
            'assignments' => $assignments,
            'assignCompanies' => $canAssign
                ? FranchiseCompanies::query()->orderBy('name_ar')->get(['id', 'name_ar', 'name_en'])
                : collect(),
        ];
    }

    public function assign(Request $request)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('OpsVisits', 'update'));
        $this->assertGrantor();

        $data = $request->validate([
            'franchise_company_id' => 'required|integer',
            'employee_id' => 'required|integer',
        ]);

        $companyId = (int) $data['franchise_company_id'];
        $employeeId = (int) $data['employee_id'];
        FranchiseDataAccess::assertCanAccessCompany($companyId);

        $employee = Employee::query()->findOrFail($employeeId);
        $employeeFranchise = (int) ($employee->franchise_id ?? 0);
        if ($employeeFranchise !== 0 && $employeeFranchise !== $companyId) {
            return redirect()
                ->route($this->routeName('index'), ['franchise_id' => $companyId])
                ->with('error', __('franchise::lang.ops_visit_employee_mismatch'));
        }

        FranchiseOpsAssignee::query()->updateOrCreate(
            ['franchise_company_id' => $companyId],
            [
                'employee_id' => $employeeId,
                'assigned_by' => auth()->id(),
            ]
        );

        return redirect()
            ->route($this->routeName('index'), ['franchise_id' => $companyId])
            ->with('success', __('franchise::lang.ops_visit_assigned'));
    }

    public function unassign(int $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('OpsVisits', 'update'));
        $this->assertGrantor();

        $row = FranchiseOpsAssignee::query()->findOrFail($id);
        FranchiseDataAccess::assertCanAccessCompany((int) $row->franchise_company_id);
        $row->delete();

        return redirect()
            ->route($this->routeName('index'))
            ->with('success', __('franchise::lang.ops_visit_unassigned'));
    }

    public function employees(Request $request)
    {
        $this->authorizeShow();

        $companyId = FranchiseDataAccess::isFranchisee()
            ? (int) auth()->user()->franchise_id
            : (int) $request->get('franchise_company_id', 0);

        if ($companyId <= 0) {
            return response()->json(['data' => []]);
        }

        FranchiseDataAccess::assertCanAccessCompany($companyId);

        $rows = Employee::query()
            ->where(function ($q) use ($companyId) {
                $q->where('franchise_id', $companyId)->orWhereNull('franchise_id');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'franchise_id']);

        return response()->json([
            'data' => $rows->map(fn (Employee $row) => [
                'id' => $row->id,
                'name' => $row->name ?: ('#'.$row->id),
                'email' => $row->email,
                'is_hq' => empty($row->franchise_id),
            ]),
        ]);
    }
}
