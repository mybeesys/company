<?php

declare(strict_types=1);

namespace Modules\Establishment\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Establishment\Services\PosBusinessDayService;
use Modules\Franchise\Support\FranchiseDataAccess;

class PosSettingsApiController extends Controller
{
    public function show(Request $request)
    {
        $establishmentId = (int) $request->query('establishment_id', $request->input('establishment_id', 0));
        if ($establishmentId <= 0) {
            return response()->json([
                'ok' => false,
                'code' => 'establishment_id_required',
                'message' => app()->getLocale() === 'ar'
                    ? 'establishment_id مطلوب.'
                    : 'establishment_id is required.',
            ], 422);
        }

        FranchiseDataAccess::assertCanAccessEstablishment($establishmentId);

        return response()->json([
            'ok' => true,
            'data' => PosBusinessDayService::apiPayload($establishmentId),
        ]);
    }

    public function open(Request $request)
    {
        $data = $request->validate([
            'establishment_id' => ['required', 'integer'],
            'user_id' => ['nullable', 'integer'],
            'creator_id' => ['nullable', 'integer'],
            'business_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $establishmentId = (int) $data['establishment_id'];
        FranchiseDataAccess::assertCanAccessEstablishment($establishmentId);

        $result = PosBusinessDayService::openDay(
            $establishmentId,
            $this->actorId($data),
            $data['business_date'] ?? null,
            $data['notes'] ?? null
        );

        return response()->json([
            'ok' => (bool) $result['ok'],
            'code' => $result['code'] ?? null,
            'message' => $result['message'],
            'data' => PosBusinessDayService::apiPayload($establishmentId),
        ], $result['ok'] ? 200 : 422);
    }

    public function close(Request $request)
    {
        $data = $request->validate([
            'establishment_id' => ['required', 'integer'],
            'user_id' => ['nullable', 'integer'],
            'creator_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $establishmentId = (int) $data['establishment_id'];
        FranchiseDataAccess::assertCanAccessEstablishment($establishmentId);

        $result = PosBusinessDayService::closeDay(
            $establishmentId,
            $this->actorId($data),
            $data['notes'] ?? null
        );

        return response()->json([
            'ok' => (bool) $result['ok'],
            'code' => $result['code'] ?? null,
            'message' => $result['message'],
            'open_shifts' => (int) ($result['open_shifts'] ?? 0),
            'data' => PosBusinessDayService::apiPayload($establishmentId),
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function actorId(array $data): int
    {
        return (int) ($data['user_id'] ?? $data['creator_id'] ?? 0);
    }
}
