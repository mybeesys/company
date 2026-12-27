<?php

declare(strict_types=1);

namespace Modules\Establishment\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Modules\Establishment\Models\PosBusinessDay;
use Modules\General\Models\CashRegister;

final class PosBusinessDayService
{
    /**
     * @param  array<string, mixed>|null  $settings
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function windowForBusinessDate(string $businessDate, ?array $settings = null): array
    {
        $settings ??= PosSettings::get();
        $tz = (string) $settings['timezone'];
        $start = Carbon::parse($businessDate.' '.$settings['day_start_time'].':00', $tz);
        $end = Carbon::parse($businessDate.' '.$settings['day_end_time'].':00', $tz);
        if ($end->lte($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    /**
     * @param  array<string, mixed>|null  $settings
     */
    public static function businessDateFor(Carbon|string $at, ?array $settings = null): string
    {
        $settings ??= PosSettings::get();
        $tz = (string) $settings['timezone'];
        $local = $at instanceof Carbon ? $at->copy()->timezone($tz) : Carbon::parse($at, $tz)->timezone($tz);
        $calendarDate = $local->toDateString();
        [$start] = self::windowForBusinessDate($calendarDate, $settings);

        if ($local->lt($start)) {
            return $local->copy()->subDay()->toDateString();
        }

        return $calendarDate;
    }

    public static function stampRegister(CashRegister $register): void
    {
        if (! Schema::hasColumn('cash_registers', 'business_date')) {
            return;
        }

        $at = $register->created_at ?: now();
        $register->forceFill([
            'business_date' => self::resolveBusinessDate($at, (int) $register->establishment_id),
        ])->save();
    }

    public static function resolveBusinessDate(Carbon|string $at, int $establishmentId): string
    {
        $local = $at instanceof Carbon ? $at->copy() : Carbon::parse($at);
        if (self::daysTableReady() && $establishmentId > 0) {
            $manual = PosBusinessDay::query()
                ->where('establishment_id', $establishmentId)
                ->where('opened_at', '<=', $local)
                ->where(function ($query) use ($local) {
                    $query->whereNull('closed_at')
                        ->orWhere('closed_at', '>', $local);
                })
                ->orderByDesc('opened_at')
                ->first();
            if ($manual) {
                return $manual->business_date->toDateString();
            }
        }

        return self::businessDateFor($local);
    }

    /**
     * @return array{ok: bool, message: string, day?: PosBusinessDay}
     */
    public static function openDay(int $establishmentId, int $userId, ?string $businessDate = null, ?string $notes = null): array
    {
        if (! self::daysTableReady()) {
            return ['ok' => false, 'code' => 'days_table_missing', 'message' => __('establishment::pos-settings.days_table_missing')];
        }

        $open = PosBusinessDay::query()
            ->where('establishment_id', $establishmentId)
            ->where('status', 'open')
            ->first();
        if ($open) {
            return ['ok' => false, 'code' => 'day_already_open', 'message' => __('establishment::pos-settings.day_already_open')];
        }

        $date = $businessDate ?: self::businessDateFor(now());
        $existing = PosBusinessDay::query()
            ->where('establishment_id', $establishmentId)
            ->whereDate('business_date', $date)
            ->first();
        if ($existing) {
            return ['ok' => false, 'code' => 'day_already_recorded', 'message' => __('establishment::pos-settings.day_already_recorded')];
        }

        $day = PosBusinessDay::query()->create([
            'establishment_id' => $establishmentId,
            'business_date' => $date,
            'opened_at' => now(),
            'opened_by' => $userId,
            'status' => 'open',
            'notes' => $notes,
        ]);

        return ['ok' => true, 'code' => 'day_opened', 'message' => __('establishment::pos-settings.day_opened'), 'day' => $day];
    }

    /**
     * @return array{ok: bool, message: string, day?: PosBusinessDay, open_shifts?: int}
     */
    public static function closeDay(int $establishmentId, int $userId, ?string $notes = null): array
    {
        if (! self::daysTableReady()) {
            return ['ok' => false, 'code' => 'days_table_missing', 'message' => __('establishment::pos-settings.days_table_missing')];
        }

        $day = PosBusinessDay::query()
            ->where('establishment_id', $establishmentId)
            ->where('status', 'open')
            ->first();
        if (! $day) {
            return ['ok' => false, 'code' => 'no_open_day', 'message' => __('establishment::pos-settings.no_open_day')];
        }

        $openShifts = CashRegister::query()
            ->where('establishment_id', $establishmentId)
            ->where('status', 'open')
            ->count();

        $day->forceFill([
            'closed_at' => now(),
            'closed_by' => $userId,
            'status' => 'closed',
            'notes' => $notes ?: $day->notes,
        ])->save();

        return [
            'ok' => true,
            'code' => $openShifts > 0 ? 'day_closed_with_open_shifts' : 'day_closed',
            'message' => $openShifts > 0
                ? __('establishment::pos-settings.day_closed_with_open_shifts', ['count' => $openShifts])
                : __('establishment::pos-settings.day_closed'),
            'day' => $day->fresh(),
            'open_shifts' => $openShifts,
        ];
    }

    /**
     * Cashier / dashboard payload for the current business day.
     *
     * @return array<string, mixed>
     */
    public static function apiPayload(int $establishmentId = 0): array
    {
        $settings = PosSettings::get();
        $businessDate = self::businessDateFor(now(), $settings);
        [$windowStart, $windowEnd] = self::windowForBusinessDate($businessDate, $settings);

        $openDay = null;
        $snapshot = null;
        if ($establishmentId > 0 && self::daysTableReady()) {
            $openDay = PosBusinessDay::query()
                ->where('establishment_id', $establishmentId)
                ->where('status', 'open')
                ->first();
            if ($openDay) {
                $businessDate = $openDay->business_date->toDateString();
                [$windowStart, $windowEnd] = self::windowForBusinessDate($businessDate, $settings);
            }
            $snapshot = self::daySnapshot($establishmentId, $businessDate);
        }

        return [
            'timezone' => $settings['timezone'],
            'day_start_time' => $settings['day_start_time'],
            'day_end_time' => $settings['day_end_time'],
            'configured' => PosSettings::configured(),
            'establishment_id' => $establishmentId > 0 ? $establishmentId : null,
            'business_date' => $businessDate,
            'window_start' => $windowStart->format('Y-m-d H:i:s'),
            'window_end' => $windowEnd->format('Y-m-d H:i:s'),
            'day_open' => $openDay !== null,
            'day' => $openDay ? [
                'id' => (int) $openDay->id,
                'business_date' => $openDay->business_date->toDateString(),
                'status' => (string) $openDay->status,
                'opened_at' => optional($openDay->opened_at)?->timezone($settings['timezone'])->format('Y-m-d H:i:s'),
                'closed_at' => optional($openDay->closed_at)?->timezone($settings['timezone'])->format('Y-m-d H:i:s'),
            ] : null,
            'summary' => $snapshot ? [
                'hours' => self::formatHours((float) $snapshot['hours']),
                'shift_count' => (int) $snapshot['shift_count'],
                'open_shifts' => (int) $snapshot['open_shifts'],
                'closed_shifts' => (int) $snapshot['closed_shifts'],
            ] : null,
            'cashier_shift_unchanged' => true,
        ];
    }

    public static function hoursBetween(?Carbon $from, ?Carbon $to): float
    {
        if (! $from) {
            return 0.0;
        }

        $end = $to ?: now();

        return round(max(0, $from->diffInMinutes($end) / 60), 2);
    }

    public static function formatHours(float $hours): string
    {
        $totalMinutes = (int) round($hours * 60);
        $h = intdiv($totalMinutes, 60);
        $m = $totalMinutes % 60;

        return sprintf('%d:%02d', $h, $m);
    }

    /**
     * @return array<string, mixed>
     */
    public static function daySnapshot(int $establishmentId, string $businessDate): array
    {
        $settings = PosSettings::get();
        [$windowStart, $windowEnd] = self::windowForBusinessDate($businessDate, $settings);
        $manual = self::daysTableReady()
            ? PosBusinessDay::query()
                ->where('establishment_id', $establishmentId)
                ->whereDate('business_date', $businessDate)
                ->first()
            : null;

        $from = $manual?->opened_at ?: $windowStart;
        $to = $manual?->closed_at ?: ($manual && $manual->status === 'open' ? now() : $windowEnd);

        $shifts = CashRegister::query()
            ->where('establishment_id', $establishmentId)
            ->where(function ($query) use ($businessDate, $from, $to) {
                if (Schema::hasColumn('cash_registers', 'business_date')) {
                    $query->whereDate('business_date', $businessDate)
                        ->orWhere(function ($inner) use ($from, $to) {
                            $inner->whereNull('business_date')
                                ->where('created_at', '>=', $from)
                                ->where('created_at', '<', $to);
                        });
                } else {
                    $query->where('created_at', '>=', $from)
                        ->where('created_at', '<', $to);
                }
            })
            ->orderBy('created_at')
            ->get();

        $firstOpen = $shifts->min('created_at');
        $lastClose = $shifts->where('status', '!=', 'open')->max('closed_at');

        return [
            'business_date' => $businessDate,
            'establishment_id' => $establishmentId,
            'status' => $manual?->status ?? 'auto',
            'opened_at' => $from,
            'closed_at' => $manual?->closed_at,
            'window_start' => $windowStart,
            'window_end' => $windowEnd,
            'hours' => self::hoursBetween($from instanceof Carbon ? $from : Carbon::parse($from), $to instanceof Carbon ? $to : Carbon::parse($to)),
            'shift_count' => $shifts->count(),
            'open_shifts' => $shifts->where('status', 'open')->count(),
            'closed_shifts' => $shifts->where('status', 'close')->count(),
            'first_shift_at' => $firstOpen,
            'last_shift_closed_at' => $lastClose,
            'shifts' => $shifts,
        ];
    }

    public static function daysTableReady(): bool
    {
        try {
            return Schema::hasTable('pos_business_days');
        } catch (\Throwable) {
            return false;
        }
    }
}
