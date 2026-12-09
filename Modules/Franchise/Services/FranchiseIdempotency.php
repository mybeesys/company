<?php

namespace Modules\Franchise\Services;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Franchise\Models\FranchiseIdempotencyKey;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Idempotency for franchise permission sync / approval / sensitive retries.
 * Header: Idempotency-Key (or request input idempotency_key).
 */
final class FranchiseIdempotency
{
    public const HEADER = 'Idempotency-Key';

    /**
     * Run $handler once per (key, scope). Replays return the stored JSON response.
     *
     * @param  callable(): array{0: int, 1: array<string, mixed>}  $handler  returns [statusCode, body]
     */
    public function run(Request $request, string $scope, callable $handler, ?int $franchiseId = null): JsonResponse
    {
        $key = $this->resolveKey($request);
        if ($key === null || $key === '') {
            [$code, $body] = $handler();

            return response()->json($body, $code);
        }

        $payloadHash = $this->hashPayload($request, $scope);
        $actorId = auth()->id();

        return DB::transaction(function () use ($key, $scope, $payloadHash, $handler, $franchiseId, $actorId) {
            $row = FranchiseIdempotencyKey::query()
                ->where('key', $key)
                ->where('scope', $scope)
                ->lockForUpdate()
                ->first();

            if ($row) {
                if ($row->isExpired()) {
                    $row->delete();
                    $row = null;
                } elseif ($row->request_hash !== $payloadHash) {
                    throw new HttpException(409, __('franchise::lang.idempotency_key_conflict'));
                } elseif ($row->isCompleted()) {
                    return response()->json($row->response_body ?? [], (int) ($row->response_code ?: 200));
                } elseif ($row->status === 'processing') {
                    throw new HttpException(409, __('franchise::lang.idempotency_in_progress'));
                }
            }

            if (! $row) {
                $row = FranchiseIdempotencyKey::create([
                    'key' => $key,
                    'scope' => $scope,
                    'request_hash' => $payloadHash,
                    'franchise_id' => $franchiseId,
                    'actor_id' => $actorId,
                    'status' => 'processing',
                    'expires_at' => now()->addDays(7),
                ]);
            }

            try {
                [$code, $body] = $handler();
                $row->update([
                    'status' => 'completed',
                    'response_code' => $code,
                    'response_body' => $body,
                ]);

                return response()->json($body, $code);
            } catch (\Throwable $e) {
                $row->update(['status' => 'failed']);
                throw $e;
            }
        });
    }

    public function resolveKey(Request $request): ?string
    {
        $header = $request->header(self::HEADER);
        if (is_string($header) && trim($header) !== '') {
            return trim($header);
        }

        $input = $request->input('idempotency_key');
        if (is_string($input) && trim($input) !== '') {
            return trim($input);
        }

        return null;
    }

    private function hashPayload(Request $request, string $scope): string
    {
        $data = $request->except(['_token', 'idempotency_key']);
        ksort($data);

        return hash('sha256', $scope.'|'.json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
