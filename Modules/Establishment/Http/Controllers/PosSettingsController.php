<?php

declare(strict_types=1);

namespace Modules\Establishment\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Establishment\Http\Requests\UpdatePosSettingsRequest;
use Modules\Establishment\Models\Establishment;
use Modules\Establishment\Models\PosBusinessDay;
use Modules\Establishment\Services\PosBusinessDayService;
use Modules\Establishment\Services\PosSettings;
use Modules\Franchise\Support\FranchiseDataAccess;

class PosSettingsController extends Controller
{
    public function edit(Request $request)
    {
        $settings = PosSettings::get();
        $branches = $this->branches();
        $selectedBranchId = (int) $request->query('establishment_id', (int) ($branches->first()->id ?? 0));
        if ($selectedBranchId > 0) {
            FranchiseDataAccess::assertCanAccessEstablishment($selectedBranchId);
        }

        $businessDate = (string) $request->query('business_date', PosBusinessDayService::businessDateFor(now(), $settings));
        $snapshot = $selectedBranchId > 0
            ? PosBusinessDayService::daySnapshot($selectedBranchId, $businessDate)
            : null;
        [$windowStart, $windowEnd] = PosBusinessDayService::windowForBusinessDate($businessDate, $settings);

        $recentDays = PosBusinessDayService::daysTableReady()
            ? PosBusinessDay::query()
                ->with('establishment:id,name,name_en')
                ->when($selectedBranchId > 0, fn ($q) => $q->where('establishment_id', $selectedBranchId))
                ->orderByDesc('business_date')
                ->limit(14)
                ->get()
            : collect();

        $openDay = $selectedBranchId > 0 && PosBusinessDayService::daysTableReady()
            ? PosBusinessDay::query()
                ->where('establishment_id', $selectedBranchId)
                ->where('status', 'open')
                ->first()
            : null;

        return view('establishment::settings.pos', [
            'settings' => $settings,
            'branches' => $branches,
            'selectedBranchId' => $selectedBranchId,
            'businessDate' => $businessDate,
            'snapshot' => $snapshot,
            'windowStart' => $windowStart,
            'windowEnd' => $windowEnd,
            'recentDays' => $recentDays,
            'openDay' => $openDay,
            'configured' => PosSettings::configured(),
        ]);
    }

    public function update(UpdatePosSettingsRequest $request)
    {
        PosSettings::save($request->validated());

        return to_route('pos-settings.edit')
            ->with('success', __('establishment::responses.updated_successfully', [
                'name' => __('establishment::pos-settings.page_title'),
            ]));
    }

    public function openDay(Request $request)
    {
        $data = $request->validate([
            'establishment_id' => ['required', 'integer'],
            'business_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        FranchiseDataAccess::assertCanAccessEstablishment((int) $data['establishment_id']);

        $result = PosBusinessDayService::openDay(
            (int) $data['establishment_id'],
            (int) auth()->id(),
            $data['business_date'] ?? null,
            $data['notes'] ?? null
        );

        return to_route('pos-settings.edit', [
            'establishment_id' => $data['establishment_id'],
            'business_date' => $data['business_date'] ?? PosBusinessDayService::businessDateFor(now()),
        ])->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function closeDay(Request $request)
    {
        $data = $request->validate([
            'establishment_id' => ['required', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        FranchiseDataAccess::assertCanAccessEstablishment((int) $data['establishment_id']);

        $result = PosBusinessDayService::closeDay(
            (int) $data['establishment_id'],
            (int) auth()->id(),
            $data['notes'] ?? null
        );

        return to_route('pos-settings.edit', [
            'establishment_id' => $data['establishment_id'],
        ])->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    private function branches()
    {
        return Establishment::query()
            ->notMain()
            ->orderBy('name')
            ->get(['id', 'name', 'name_en']);
    }
}
