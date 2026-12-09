<?php

namespace Modules\Franchise\Services;

use Modules\Franchise\Models\FranchiseAuditLog;

/**
 * Append-only audit writer for sensitive franchise operations.
 */
final class FranchiseAuditLogger
{
    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function record(
        string $entityType,
        string $event,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $franchiseId = null,
        ?int $contractId = null,
        ?int $establishmentId = null,
        ?int $actorId = null,
        ?\DateTimeInterface $effectiveAt = null,
        ?string $idempotencyKey = null,
    ): FranchiseAuditLog {
        $log = new FranchiseAuditLog([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'franchise_id' => $franchiseId,
            'contract_id' => $contractId,
            'establishment_id' => $establishmentId,
            'event' => $event,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'actor_id' => $actorId ?? auth()->id(),
            'effective_at' => $effectiveAt,
            'idempotency_key' => $idempotencyKey,
            'created_at' => now(),
        ]);

        $log->save();

        return $log;
    }

    /**
     * Diff only changed keys for cleaner audit payloads.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function changedOnly(array $before, array $after): array
    {
        $old = [];
        $new = [];
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));

        foreach ($keys as $key) {
            $b = $before[$key] ?? null;
            $a = $after[$key] ?? null;
            if ($b != $a) {
                $old[$key] = $b;
                $new[$key] = $a;
            }
        }

        return [$old, $new];
    }
}
