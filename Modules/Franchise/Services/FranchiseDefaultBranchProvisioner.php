<?php

namespace Modules\Franchise\Services;

use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Support\FranchiseAuditEvents;

/**
 * Ensures each franchisee company gets a usable leaf branch after the first contract.
 */
final class FranchiseDefaultBranchProvisioner
{
    public const DEFAULT_NAME_AR = 'الفرع المركزي';

    public const DEFAULT_NAME_EN = 'Central Branch';

    /**
     * Create the default central branch when the franchise has none.
     * Idempotent — returns null when a branch already exists.
     */
    public function ensure(FranchiseCompanies $franchise): ?Establishment
    {
        $franchiseId = (int) $franchise->id;

        $alreadyHasBranch = Establishment::withoutGlobalScope('excludeFranchise')
            ->where('franchise_id', $franchiseId)
            ->exists();

        if ($alreadyHasBranch) {
            return null;
        }

        $code = $this->uniqueCode($franchiseId);

        $branch = Establishment::create([
            'name' => self::DEFAULT_NAME_AR,
            'name_en' => self::DEFAULT_NAME_EN,
            'code' => $code,
            'city' => $franchise->city ?: 'riyadh',
            'street' => $franchise->street,
            'address' => $franchise->street ?: $franchise->national_address,
            'contact_details' => $franchise->mobile ?: $franchise->tel,
            'franchise_id' => $franchiseId,
            'is_franchise' => 1,
            'is_main' => 0,
            'is_active' => 1,
            'parent_id' => null,
        ]);

        try {
            \Modules\Establishment\database\seeders\DefaultEstablishmentPaymentMethodsSeeder::seedForEstablishment(
                (int) $branch->id
            );
        } catch (\Throwable) {
            // Payment method seeding must not block branch provisioning.
        }

        try {
            app(FranchiseAuditLogger::class)->record(
                entityType: 'est_establishments',
                event: FranchiseAuditEvents::CREATED,
                entityId: (int) $branch->id,
                newValues: [
                    'franchise_id' => $franchiseId,
                    'code' => $branch->code,
                    'name' => $branch->name,
                    'name_en' => $branch->name_en,
                    'default_central' => true,
                ],
                franchiseId: $franchiseId,
                establishmentId: (int) $branch->id,
            );
        } catch (\Throwable) {
            // Audit must not block provisioning.
        }

        return $branch;
    }

    protected function uniqueCode(int $franchiseId): string
    {
        $base = 'FR-'.$franchiseId.'-CENTRAL';
        $code = $base;
        $i = 1;

        while (
            Establishment::withoutGlobalScope('excludeFranchise')
                ->where('code', $code)
                ->exists()
        ) {
            $code = $base.'-'.$i;
            $i++;
        }

        return $code;
    }
}
