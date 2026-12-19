<?php

namespace Modules\Franchise\Support;

use Illuminate\Support\Facades\DB;
use Modules\Employee\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Keeps the franchisee EMS role from receiving franchise-hub / cross-tenant powers.
 */
final class FranchiseeRolePermissions
{
    public const ROLE_NAME = 'صلاحيات ممنوح';

    /**
     * Permission name prefixes a franchisee role must never hold.
     *
     * @return list<string>
     */
    public static function deniedNamePrefixes(): array
    {
        // Hub admin + fee mutation denied. Supply.* and Fees.show stay allowed for franchisees.
        return [
            'Franchise Companies.all.',
            'Franchise Companies.Companies.',
            'Franchise Companies.Branches.',
            'Franchise Companies.Products.',
            'Franchise Companies.Menus.',
            'Franchise Companies.Fees.create',
            'Franchise Companies.Fees.update',
            'Franchise Companies.Fees.delete',
            'Franchise Companies.Visits.create',
            'Franchise Companies.Visits.update',
            'Franchise Companies.Visits.delete',
            'Franchise Companies.OpsVisits.create',
            'Franchise Companies.OpsVisits.update',
            'Franchise Companies.OpsVisits.delete',
            'Franchise Companies.Reports.',
        ];
    }

    /**
     * @return list<int>
     */
    public static function allowedPermissionIds(): array
    {
        $query = Permission::query();

        $table = config('permission.table_names.permissions', 'permissions');
        if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'type')) {
            $query->whereIn('type', ['pos', 'ems']);
        }

        foreach (self::deniedNamePrefixes() as $prefix) {
            $query->where('name', 'not like', $prefix.'%');
        }

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public static function syncRolePermissions(?Role $role = null): Role
    {
        if (! $role) {
            $existing = DB::table('roles')->where('name', self::ROLE_NAME)->first();
            if ($existing) {
                $role = Role::find($existing->id);
            }
        }

        if (! $role) {
            $roleId = DB::table('roles')->insertGetId([
                'name' => self::ROLE_NAME,
                'guard_name' => 'web',
                'type' => 'ems',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $role = Role::find($roleId);
        }

        $ids = self::allowedPermissionIds();
        if ($role && $ids !== []) {
            $beforeCount = $role->permissions()->count();
            $role->permissions()->sync($ids);

            try {
                app(\Modules\Franchise\Services\FranchiseAuditLogger::class)->record(
                    entityType: 'franchisee_role',
                    event: \Modules\Franchise\Support\FranchiseAuditEvents::ROLE_SYNCED,
                    entityId: (int) $role->id,
                    oldValues: ['permission_count' => $beforeCount],
                    newValues: [
                        'role' => self::ROLE_NAME,
                        'permission_count' => count($ids),
                        'denied_prefixes' => self::deniedNamePrefixes(),
                    ],
                );
            } catch (\Throwable) {
                // Audit must never block role sync.
            }
        }

        return $role;
    }
}
