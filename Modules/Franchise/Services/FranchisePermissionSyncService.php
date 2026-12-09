<?php

namespace Modules\Franchise\Services;

use App\Helpers\FranchiseProductCatalog;
use Illuminate\Support\Facades\DB;
use Modules\Franchise\Support\FranchiseAuditEvents;

/**
 * Safe diff/sync for franchise product & custom-menu permissions (no delete-all + insert).
 */
final class FranchisePermissionSyncService
{
    public function __construct(
        private readonly FranchiseAuditLogger $audit,
    ) {}

    /**
     * @param  list<array{id:int|string, type:string}>  $permissions
     * @return array{added:int, removed:int, unchanged:int, snapshot: list<array{permitted_id:int, permitted_type:string}>}
     */
    public function syncProductPermissions(int $franchiseId, array $permissions, ?string $idempotencyKey = null): array
    {
        $desired = [];
        foreach ($permissions as $p) {
            $id = (int) ($p['id'] ?? 0);
            $type = FranchiseProductCatalog::normalizePermittedType((string) ($p['type'] ?? ''));
            if ($id <= 0 || $type === '') {
                continue;
            }
            $desired[$type.':'.$id] = [
                'franchise_id' => $franchiseId,
                'permitted_id' => $id,
                'permitted_type' => $type,
            ];
        }

        return DB::transaction(function () use ($franchiseId, $desired, $idempotencyKey) {
            $existingRows = DB::table('franchise_product_permissions')
                ->where('franchise_id', $franchiseId)
                ->lockForUpdate()
                ->get();

            $existing = [];
            foreach ($existingRows as $row) {
                // Treat legacy ingredient alias as the same grant key as canonical ingredint.
                $normalizedType = FranchiseProductCatalog::normalizePermittedType((string) $row->permitted_type);
                $key = $normalizedType.':'.$row->permitted_id;
                // Prefer keeping a canonical row if both aliases exist.
                if (! isset($existing[$key]) || $row->permitted_type === $normalizedType) {
                    $existing[$key] = $row;
                }
            }

            $toAdd = array_diff_key($desired, $existing);
            $toRemove = array_diff_key($existing, $desired);
            $unchanged = count($desired) - count($toAdd);

            if ($toRemove !== []) {
                foreach ($toRemove as $row) {
                    $types = FranchiseProductCatalog::expandPermittedTypes(
                        FranchiseProductCatalog::normalizePermittedType((string) $row->permitted_type)
                    );
                    DB::table('franchise_product_permissions')
                        ->where('franchise_id', $franchiseId)
                        ->where('permitted_id', (int) $row->permitted_id)
                        ->whereIn('permitted_type', $types)
                        ->delete();
                }
            }

            $now = now();
            foreach ($toAdd as $row) {
                DB::table('franchise_product_permissions')->insert([
                    'franchise_id' => $row['franchise_id'],
                    'permitted_id' => $row['permitted_id'],
                    'permitted_type' => $row['permitted_type'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->canonicalizeIngredientPermissionRows($franchiseId);

            $snapshot = array_values(array_map(fn ($r) => [
                'permitted_id' => $r['permitted_id'],
                'permitted_type' => $r['permitted_type'],
            ], $desired));

            $this->audit->record(
                entityType: 'franchise_product_permissions',
                event: FranchiseAuditEvents::PERMISSION_SYNCED,
                entityId: $franchiseId,
                oldValues: [
                    'count' => count($existing),
                    'removed' => array_values(array_map(fn ($r) => [
                        'permitted_id' => (int) $r->permitted_id,
                        'permitted_type' => $r->permitted_type,
                    ], $toRemove)),
                ],
                newValues: [
                    'count' => count($desired),
                    'added' => array_values(array_map(fn ($r) => [
                        'permitted_id' => $r['permitted_id'],
                        'permitted_type' => $r['permitted_type'],
                    ], $toAdd)),
                    'snapshot' => $snapshot,
                ],
                franchiseId: $franchiseId,
                idempotencyKey: $idempotencyKey,
            );

            return [
                'added' => count($toAdd),
                'removed' => count($toRemove),
                'unchanged' => $unchanged,
                'snapshot' => $snapshot,
            ];
        });
    }

    /**
     * @param  list<int|string>  $menuIds
     * @param  list<int|string>  $productsToGrant
     * @return array{menus_added:int, menus_removed:int, products_granted:int}
     */
    public function syncCustomMenuPermissions(
        int $franchiseId,
        array $menuIds,
        array $productsToGrant = [],
        ?string $idempotencyKey = null,
    ): array {
        $desiredMenus = array_values(array_unique(array_map('intval', $menuIds)));
        $desiredMenus = array_values(array_filter($desiredMenus, fn ($id) => $id > 0));

        return DB::transaction(function () use ($franchiseId, $desiredMenus, $productsToGrant, $idempotencyKey) {
            $existing = DB::table('franchise_custom_menu_permissions')
                ->where('franchise_id', $franchiseId)
                ->lockForUpdate()
                ->pluck('custom_menu_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $toAdd = array_values(array_diff($desiredMenus, $existing));
            $toRemove = array_values(array_diff($existing, $desiredMenus));

            if ($toRemove !== []) {
                DB::table('franchise_custom_menu_permissions')
                    ->where('franchise_id', $franchiseId)
                    ->whereIn('custom_menu_id', $toRemove)
                    ->delete();
            }

            $now = now();
            foreach ($toAdd as $menuId) {
                DB::table('franchise_custom_menu_permissions')->insert([
                    'franchise_id' => $franchiseId,
                    'custom_menu_id' => $menuId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $granted = 0;
            foreach ($productsToGrant as $pId) {
                $pId = (int) $pId;
                if ($pId <= 0) {
                    continue;
                }
                $exists = DB::table('franchise_product_permissions')
                    ->where('franchise_id', $franchiseId)
                    ->where('permitted_id', $pId)
                    ->where('permitted_type', 'product')
                    ->exists();
                if (! $exists) {
                    DB::table('franchise_product_permissions')->insert([
                        'franchise_id' => $franchiseId,
                        'permitted_id' => $pId,
                        'permitted_type' => 'product',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $granted++;
                }
            }

            $this->audit->record(
                entityType: 'franchise_custom_menu_permissions',
                event: FranchiseAuditEvents::PERMISSION_SYNCED,
                entityId: $franchiseId,
                oldValues: ['menu_ids' => $existing, 'removed' => $toRemove],
                newValues: [
                    'menu_ids' => $desiredMenus,
                    'added' => $toAdd,
                    'products_granted' => $granted,
                ],
                franchiseId: $franchiseId,
                idempotencyKey: $idempotencyKey,
            );

            return [
                'menus_added' => count($toAdd),
                'menus_removed' => count($toRemove),
                'products_granted' => $granted,
            ];
        });
    }

    /**
     * Collapse legacy `ingredient` rows into canonical `ingredint` without losing grants.
     */
    private function canonicalizeIngredientPermissionRows(int $franchiseId): void
    {
        $rows = DB::table('franchise_product_permissions')
            ->where('franchise_id', $franchiseId)
            ->whereIn('permitted_type', [
                FranchiseProductCatalog::INGREDIENT_TYPE,
                FranchiseProductCatalog::INGREDIENT_TYPE_ALIAS,
            ])
            ->orderBy('id')
            ->get();

        $byProduct = [];
        foreach ($rows as $row) {
            $byProduct[(int) $row->permitted_id][] = $row;
        }

        foreach ($byProduct as $rowsForProduct) {
            $canonical = null;
            $aliasIds = [];
            foreach ($rowsForProduct as $row) {
                if ($row->permitted_type === FranchiseProductCatalog::INGREDIENT_TYPE) {
                    $canonical = $row;
                } else {
                    $aliasIds[] = (int) $row->id;
                }
            }

            if ($canonical) {
                if ($aliasIds !== []) {
                    DB::table('franchise_product_permissions')->whereIn('id', $aliasIds)->delete();
                }
                continue;
            }

            // Only alias rows: promote the first to canonical and drop the rest.
            $first = $rowsForProduct[0];
            DB::table('franchise_product_permissions')->where('id', $first->id)->update([
                'permitted_type' => FranchiseProductCatalog::INGREDIENT_TYPE,
                'updated_at' => now(),
            ]);
            $rest = array_slice(array_map(fn ($r) => (int) $r->id, $rowsForProduct), 1);
            if ($rest !== []) {
                DB::table('franchise_product_permissions')->whereIn('id', $rest)->delete();
            }
        }
    }
}
