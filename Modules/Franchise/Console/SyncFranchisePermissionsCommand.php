<?php

namespace Modules\Franchise\Console;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Modules\Franchise\database\seeders\FranchisePermissionsSeeder;
use Modules\Franchise\Support\FranchiseeRolePermissions;

class SyncFranchisePermissionsCommand extends Command
{
    protected $signature = 'franchise:sync-permissions
        {--tenant= : Tenant id (default: all tenants)}
        {--franchisee-role : Also tighten the «صلاحيات ممنوح» role}';

    protected $description = 'Upsert Franchise dashboard permissions (EMS) inside tenant DBs (not the central DB)';

    public function handle(): int
    {
        $tenantOpt = $this->option('tenant');
        $tenants = $tenantOpt
            ? Tenant::query()->where('id', $tenantOpt)->get()
            : Tenant::all();

        if ($tenants->isEmpty()) {
            $this->error($tenantOpt
                ? "Tenant [{$tenantOpt}] not found."
                : 'No tenants found.');

            return self::FAILURE;
        }

        $exit = self::SUCCESS;

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);
            $this->info("Syncing franchise permissions for tenant [{$tenant->id}]…");

            try {
                /** @var FranchisePermissionsSeeder $seeder */
                $seeder = $this->laravel->make(FranchisePermissionsSeeder::class);
                $seeder->setCommand($this);
                $seeder->run();

                if ($this->option('franchisee-role')) {
                    FranchiseeRolePermissions::syncRolePermissions();
                    $this->line('  Franchisee role permissions tightened.');
                }

                $this->line('  Done.');
            } catch (\Throwable $e) {
                $exit = self::FAILURE;
                $this->error('  '.$e->getMessage());
            } finally {
                tenancy()->end();
            }
        }

        return $exit;
    }
}
