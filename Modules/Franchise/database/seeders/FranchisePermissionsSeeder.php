<?php

namespace Modules\Franchise\database\seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Modules\Employee\Models\Employee;
use Modules\Employee\Models\Permission;
use Modules\Franchise\Support\FranchisePermissions;
use Spatie\Permission\PermissionRegistrar;

/**
 * Upserts Franchise EMS permissions without truncating other permissions.
 * Matches by name + guard_name (tenant schema); writes type only when the column exists.
 */
class FranchisePermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $table = config('permission.table_names.permissions', 'permissions');
        $hasType = Schema::hasColumn($table, 'type');
        $created = [];

        foreach (FranchisePermissions::definitions() as $row) {
            $name = (string) ($row['name'] ?? '');
            if ($name === '') {
                continue;
            }

            $attributes = [
                'name' => $name,
                'guard_name' => 'web',
            ];

            $values = [
                'name_ar' => $row['name_ar'] ?? '',
                'description' => $row['description'] ?? '',
                'description_ar' => $row['description_ar'] ?? '',
            ];

            if ($hasType) {
                $values['type'] = $row['type'] ?? 'ems';
            }

            $permission = Permission::updateOrCreate($attributes, $values);
            $created[] = $permission;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Employee::query()->where('email', 'admin@admin.com')->first()
            ?? Employee::query()->where('user_name', 'admin')->first();
        if ($admin && $created !== []) {
            $admin->givePermissionTo(collect($created));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
