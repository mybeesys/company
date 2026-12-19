<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Franchise\Support\FranchisePermissions;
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
                'name' => FranchisePermissions::REPORTS_SHOW,
                'name_ar' => 'تقارير الامتياز',
                'description' => 'View franchisor franchise reports',
                'description_ar' => 'عرض تقارير الامتياز التجاري للمانح',
            ],
            [
                'name' => FranchisePermissions::REPORTS_PRINT,
                'name_ar' => 'تقارير الامتياز',
                'description' => 'Print and export franchisor franchise reports',
                'description_ar' => 'طباعة وتصدير تقارير الامتياز التجاري للمانح',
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

        $showId = $ids[FranchisePermissions::REPORTS_SHOW] ?? null;
        if ($showId) {
            foreach ([
                FranchisePermissions::ALL_SHOW,
                FranchisePermissions::COMPANIES_SHOW,
                FranchisePermissions::FEES_SHOW,
            ] as $source) {
                $this->copyAssignments($rolePivot, $modelPivot, $source, [$showId]);
            }
        }

        $printId = $ids[FranchisePermissions::REPORTS_PRINT] ?? null;
        if ($printId) {
            $this->copyAssignments($rolePivot, $modelPivot, FranchisePermissions::ALL_PRINT, [$printId]);
            if ($showId) {
                $this->copyAssignments($rolePivot, $modelPivot, FranchisePermissions::REPORTS_SHOW, [$printId]);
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
