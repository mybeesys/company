<?php

declare(strict_types=1);

namespace Tests\Unit;

use Modules\Establishment\Services\CashierOrderSettings;
use PHPUnit\Framework\TestCase;

final class CashierOrderSettingsTest extends TestCase
{
    public function test_defaults_use_daily_central_sequence_without_cycling(): void
    {
        $defaults = CashierOrderSettings::defaults();

        $this->assertTrue($defaults['enabled']);
        $this->assertSame('daily', $defaults['reset_policy']);
        $this->assertSame('central', $defaults['allocation']);
        $this->assertFalse($defaults['cycle_enabled']);
        $this->assertSame('dated_serial', $defaults['system_id_mode']);
    }

    public function test_preview_pads_and_prefixes_display_number(): void
    {
        $preview = CashierOrderSettings::preview(
            [
                'format_pattern' => '{prefix}{separator}{padded}',
                'separator' => '-',
                'padding' => 3,
                'show_terminal_in_display' => true,
                'kitchen_same_as_display' => true,
                'system_id_mode' => 'dated_serial',
            ],
            ['seq' => 45, 'prefix' => 'A', 'date' => '20261013']
        );

        $this->assertSame('A-045', $preview['display']);
        $this->assertSame('20261013-045', $preview['system']);
        $this->assertSame('A-045', $preview['kitchen']);
    }

    public function test_preview_drops_empty_prefix_separator(): void
    {
        $preview = CashierOrderSettings::preview(
            [
                'format_pattern' => '{prefix}{separator}{padded}',
                'separator' => '-',
                'padding' => 3,
                'global_prefix' => '',
                'show_terminal_in_display' => false,
                'allocation' => 'central',
            ],
            ['seq' => 7, 'prefix' => '']
        );

        $this->assertSame('007', $preview['display']);
    }

    public function test_preview_cycles_display_sequence(): void
    {
        $preview = CashierOrderSettings::preview(
            [
                'cycle_enabled' => true,
                'cycle_max' => 99,
                'start_number' => 1,
                'padding' => 2,
                'format_pattern' => '{padded}',
                'show_terminal_in_display' => false,
                'allocation' => 'central',
            ],
            ['seq' => 101]
        );

        $this->assertSame('02', $preview['display']);
    }

    public function test_normalize_strips_unknown_keys_and_clamps_padding(): void
    {
        $normalized = CashierOrderSettings::normalize([
            'padding' => 99,
            'hack' => 'nope',
            'reset_policy' => 'weekly',
        ]);

        $this->assertSame(8, $normalized['padding']);
        $this->assertSame('daily', $normalized['reset_policy']);
        $this->assertArrayNotHasKey('hack', $normalized);
    }

    public function test_normalize_keeps_service_type_prefixes(): void
    {
        $normalized = CashierOrderSettings::normalize([
            'service_type_prefixes' => ['1' => 'محلي', '2' => 'S-1', 'x' => 'Z'],
        ]);

        $this->assertSame(['1' => 'محلي', '2' => 'S1'], $normalized['service_type_prefixes']);
    }

    public function test_merge_keeps_unsent_keys_and_updates_only_sent_fields(): void
    {
        $current = CashierOrderSettings::normalize([
            'padding' => 3,
            'reset_policy' => 'daily',
            'terminals' => [
                '12' => ['enabled' => true, 'prefix' => 'A', 'range_from' => 1, 'range_to' => 500],
            ],
        ]);

        $merged = CashierOrderSettings::merge($current, [
            'settings' => [
                'padding' => 2,
                'terminals' => [
                    '12' => ['prefix' => 'B'],
                ],
            ],
        ]);

        $this->assertSame(2, $merged['padding']);
        $this->assertSame('daily', $merged['reset_policy']);
        $this->assertSame('B', $merged['terminals']['12']['prefix']);
        $this->assertSame(500, $merged['terminals']['12']['range_to']);
        $this->assertTrue($merged['enabled']);
    }

    public function test_merge_accepts_terminals_catalog_rows(): void
    {
        $current = CashierOrderSettings::normalize([
            'padding' => 3,
            'terminals' => [
                '12' => ['enabled' => true, 'prefix' => 'A', 'range_from' => 1, 'range_to' => 500],
            ],
        ]);

        $merged = CashierOrderSettings::merge($current, [
            'terminals_catalog' => [
                ['device_id' => 12, 'prefix' => 'C', 'enabled' => true],
            ],
        ]);

        $this->assertSame('C', $merged['terminals']['12']['prefix']);
        $this->assertSame(500, $merged['terminals']['12']['range_to']);
        $this->assertSame(3, $merged['padding']);
    }
}
