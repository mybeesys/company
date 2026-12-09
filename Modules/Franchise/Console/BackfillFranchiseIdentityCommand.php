<?php

namespace Modules\Franchise\Console;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Modules\Franchise\Services\FranchiseIdentityLinker;

class BackfillFranchiseIdentityCommand extends Command
{
    protected $signature = 'franchise:backfill-identity {--tenant= : Tenant id (default: all tenants)}';

    protected $description = 'Link existing franchise companies to customer/supplier contact IDs (tenant DBs)';

    public function handle(FranchiseIdentityLinker $linker): int
    {
        $tenantOpt = $this->option('tenant');
        $tenants = $tenantOpt
            ? Tenant::query()->where('id', $tenantOpt)->get()
            : Tenant::all();

        if ($tenants->isEmpty()) {
            $this->error($tenantOpt ? "Tenant [{$tenantOpt}] not found." : 'No tenants found.');

            return self::FAILURE;
        }

        $exit = self::SUCCESS;

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);
            $this->info("Backfilling identity for tenant [{$tenant->id}]…");

            try {
                $count = $linker->backfillMissing();
                $this->line("  Linked identity for {$count} franchise company row(s).");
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
