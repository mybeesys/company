<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Franchise\Support\FranchisePermissions;
use Modules\Franchise\Support\FranchiseeRolePermissions;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $table = config('permission.table_names.permissions', 'permissions');
        $rolePivot = config('permission.table_names.role_has_permissions', 'role_has_permissions');

        $visitShowId = DB::table($table)
            ->where('name', FranchisePermissions::VISITS_SHOW)
            ->where('guard_name', 'web')
            ->value('id');

        if (! $visitShowId) {
            return;
        }

        $roleId = DB::table('roles')->where('name', FranchiseeRolePermissions::ROLE_NAME)->value('id');
        if ($roleId) {
            $exists = DB::table($rolePivot)
                ->where('role_id', $roleId)
                ->where('permission_id', $visitShowId)
                ->exists();
            if (! $exists) {
                DB::table($rolePivot)->insert([
                    'role_id' => $roleId,
                    'permission_id' => $visitShowId,
                ]);
            }
        }

        $sources = DB::table($table)
            ->whereIn('name', [
                FranchisePermissions::SUPPLY_SHOW,
                FranchisePermissions::FEES_SHOW,
            ])
            ->where('guard_name', 'web')
            ->pluck('id');

        foreach ($sources as $sourceId) {
            foreach (DB::table($rolePivot)->where('permission_id', $sourceId)->pluck('role_id') as $rid) {
                $exists = DB::table($rolePivot)
                    ->where('role_id', $rid)
                    ->where('permission_id', $visitShowId)
                    ->exists();
                if (! $exists) {
                    DB::table($rolePivot)->insert([
                        'role_id' => $rid,
                        'permission_id' => $visitShowId,
                    ]);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep Visits.show assignments; they are additive entitlements.
    }
};
