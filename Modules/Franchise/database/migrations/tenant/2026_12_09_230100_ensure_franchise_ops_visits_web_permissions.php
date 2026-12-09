<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Franchise\Support\FranchisePermissions;
use Modules\Franchise\Support\FranchiseeRolePermissions;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * @return list<array{name: string, name_ar: string, description: string, description_ar: string}>
     */
    private function permissions(): array
    {
        return [
            [
                'name' => FranchisePermissions::OPS_VISITS_SHOW,
                'name_ar' => 'متابعة تشغيل الفروع',
                'description' => 'View franchise branch operations follow-up visits',
                'description_ar' => 'عرض زيارات متابعة تشغيل فروع الامتياز',
            ],
            [
                'name' => FranchisePermissions::OPS_VISITS_CREATE,
                'name_ar' => 'متابعة تشغيل الفروع',
                'description' => 'Start a franchise branch operations follow-up visit',
                'description_ar' => 'بدء زيارة متابعة تشغيل لفرع امتياز',
            ],
            [
                'name' => FranchisePermissions::OPS_VISITS_UPDATE,
                'name_ar' => 'متابعة تشغيل الفروع',
                'description' => 'Assign the operations supervisor, record, submit, and approve ops visits',
                'description_ar' => 'تعيين مشرف التشغيل وتسجيل واعتماد زيارات المتابعة',
            ],
            [
                'name' => FranchisePermissions::OPS_VISITS_DELETE,
                'name_ar' => 'متابعة تشغيل الفروع',
                'description' => 'Cancel a draft operations follow-up visit',
                'description_ar' => 'إلغاء مسودة زيارة متابعة تشغيل',
            ],
        ];
    }

    public function up(): void
    {
        $table = config('permission.table_names.permissions', 'permissions');
        $rolePivot = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $modelPivot = config('permission.table_names.model_has_permissions', 'model_has_permissions');

        $ids = [];
        foreach ($this->permissions() as $row) {
            $existing = DB::table($table)
                ->where('name', $row['name'])
                ->where('guard_name', 'web')
                ->first();

            if ($existing) {
                $ids[$row['name']] = (int) $existing->id;
                DB::table($table)->where('id', $existing->id)->update([
                    'name_ar' => $row['name_ar'],
                    'description' => $row['description'],
                    'description_ar' => $row['description_ar'],
                    'updated_at' => now(),
                ]);

                continue;
            }

            $ids[$row['name']] = (int) DB::table($table)->insertGetId([
                'name' => $row['name'],
                'guard_name' => 'web',
                'type' => 'ems',
                'name_ar' => $row['name_ar'],
                'description' => $row['description'],
                'description_ar' => $row['description_ar'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $crud = FranchisePermissions::crud('OpsVisits');
        foreach (['show', 'create', 'update', 'delete'] as $action) {
            $source = match ($action) {
                'show' => FranchisePermissions::ALL_SHOW,
                'create' => FranchisePermissions::ALL_CREATE,
                'update' => FranchisePermissions::ALL_UPDATE,
                'delete' => FranchisePermissions::ALL_DELETE,
            };
            $target = $crud[$action] ?? null;
            if (! $target || empty($ids[$target])) {
                continue;
            }
            $this->copyAssignments($rolePivot, $modelPivot, $source, [(int) $ids[$target]]);
        }

        $showId = $ids[FranchisePermissions::OPS_VISITS_SHOW] ?? null;
        if ($showId) {
            $roleId = DB::table('roles')->where('name', FranchiseeRolePermissions::ROLE_NAME)->value('id');
            if ($roleId) {
                $exists = DB::table($rolePivot)
                    ->where('role_id', $roleId)
                    ->where('permission_id', $showId)
                    ->exists();
                if (! $exists) {
                    DB::table($rolePivot)->insert([
                        'role_id' => $roleId,
                        'permission_id' => $showId,
                    ]);
                }
            }

            $visitShowId = DB::table($table)
                ->where('name', FranchisePermissions::VISITS_SHOW)
                ->where('guard_name', 'web')
                ->value('id');
            if ($visitShowId) {
                foreach (DB::table($rolePivot)->where('permission_id', $visitShowId)->pluck('role_id') as $rid) {
                    $exists = DB::table($rolePivot)
                        ->where('role_id', $rid)
                        ->where('permission_id', $showId)
                        ->exists();
                    if (! $exists) {
                        DB::table($rolePivot)->insert([
                            'role_id' => $rid,
                            'permission_id' => $showId,
                        ]);
                    }
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $table = config('permission.table_names.permissions', 'permissions');
        DB::table($table)
            ->whereIn('name', array_column($this->permissions(), 'name'))
            ->where('guard_name', 'web')
            ->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  list<int>  $targetIds
     */
    private function copyAssignments(string $rolePivot, string $modelPivot, string $sourceName, array $targetIds): void
    {
        $table = config('permission.table_names.permissions', 'permissions');
        $sourceId = DB::table($table)->where('name', $sourceName)->where('guard_name', 'web')->value('id');
        if (! $sourceId) {
            return;
        }

        foreach (DB::table($rolePivot)->where('permission_id', $sourceId)->pluck('role_id') as $roleId) {
            foreach ($targetIds as $permissionId) {
                $exists = DB::table($rolePivot)
                    ->where('role_id', $roleId)
                    ->where('permission_id', $permissionId)
                    ->exists();
                if (! $exists) {
                    DB::table($rolePivot)->insert([
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                    ]);
                }
            }
        }

        foreach (DB::table($modelPivot)->where('permission_id', $sourceId)->get() as $row) {
            foreach ($targetIds as $permissionId) {
                $exists = DB::table($modelPivot)
                    ->where('permission_id', $permissionId)
                    ->where('model_type', $row->model_type)
                    ->where('model_id', $row->model_id)
                    ->exists();
                if (! $exists) {
                    DB::table($modelPivot)->insert([
                        'permission_id' => $permissionId,
                        'model_type' => $row->model_type,
                        'model_id' => $row->model_id,
                    ]);
                }
            }
        }
    }
};
