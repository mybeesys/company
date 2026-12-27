<?php

declare(strict_types=1);

namespace Tests\Unit;

use Carbon\Carbon;
use Modules\Establishment\Services\PosBusinessDayService;
use Modules\Establishment\Services\PosSettings;
use PHPUnit\Framework\TestCase;

final class PosBusinessDayServiceTest extends TestCase
{
    public function test_default_window_rolls_at_four_am(): void
    {
        $settings = PosSettings::defaults();
        [$start, $end] = PosBusinessDayService::windowForBusinessDate('2026-12-27', $settings);

        $this->assertSame('04:00', $settings['day_start_time']);
        $this->assertSame('04:00', $settings['day_end_time']);
        $this->assertSame('2026-12-27 04:00:00', $start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-28 04:00:00', $end->format('Y-m-d H:i:s'));
        $this->assertSame(
            '2026-12-26',
            PosBusinessDayService::businessDateFor(Carbon::parse('2026-12-27 03:30:00', 'Asia/Riyadh'), $settings)
        );
        $this->assertSame(
            '2026-12-27',
            PosBusinessDayService::businessDateFor(Carbon::parse('2026-12-27 04:00:00', 'Asia/Riyadh'), $settings)
        );
    }

    public function test_overnight_window_keeps_after_midnight_on_previous_business_day(): void
    {
        $settings = PosSettings::normalize([
            'day_start_time' => '07:00',
            'day_end_time' => '02:00',
        ]);

        [$start, $end] = PosBusinessDayService::windowForBusinessDate('2026-12-27', $settings);
        $this->assertSame('2026-12-27 07:00:00', $start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-28 02:00:00', $end->format('Y-m-d H:i:s'));

        $this->assertSame(
            '2026-12-27',
            PosBusinessDayService::businessDateFor(Carbon::parse('2026-12-28 01:15:00', 'Asia/Riyadh'), $settings)
        );
        $this->assertSame(
            '2026-12-28',
            PosBusinessDayService::businessDateFor(Carbon::parse('2026-12-28 07:00:00', 'Asia/Riyadh'), $settings)
        );
    }

    public function test_normalize_falls_back_to_midnight_for_invalid_times(): void
    {
        $normalized = PosSettings::normalize([
            'day_start_time' => '25:99',
            'day_end_time' => 'abc',
        ]);

        $this->assertSame('04:00', $normalized['day_start_time']);
        $this->assertSame('04:00', $normalized['day_end_time']);
        $this->assertSame('Asia/Riyadh', $normalized['timezone']);
    }

    public function test_format_hours_uses_hours_and_minutes(): void
    {
        $this->assertSame('19:30', PosBusinessDayService::formatHours(19.5));
    }
}
