<?php

declare(strict_types=1);

namespace Tests\Unit;

use Modules\Establishment\Services\CashierOrderNumberAllocator;
use Modules\Establishment\Services\CashierOrderSettings;
use PHPUnit\Framework\TestCase;

final class CashierOrderNumberAllocatorTest extends TestCase
{
    public function test_central_prefix_hides_terminal_when_disabled(): void
    {
        $settings = CashierOrderSettings::normalize([
            'allocation' => 'central',
            'show_terminal_in_display' => false,
            'global_prefix' => 'Q',
        ]);

        $prefix = CashierOrderNumberAllocator::resolvePrefix($settings, null, [
            'enabled' => true,
            'prefix' => 'A',
            'range_from' => 1,
            'range_to' => 500,
        ]);

        $this->assertSame('Q', $prefix);
    }

    public function test_prefix_allocation_uses_terminal_prefix(): void
    {
        $settings = CashierOrderSettings::normalize([
            'allocation' => 'prefix',
            'show_terminal_in_display' => true,
            'global_prefix' => '',
        ]);

        $prefix = CashierOrderNumberAllocator::resolvePrefix($settings, null, [
            'enabled' => true,
            'prefix' => 'B2',
            'range_from' => 1,
            'range_to' => 500,
        ]);

        $this->assertSame('B2', $prefix);
    }

    public function test_dining_prefix_prefers_service_type_used_by_cashier(): void
    {
        $settings = CashierOrderSettings::normalize([
            'apply_dining_prefixes' => true,
            'dining_type_prefixes' => ['9' => 'D'],
            'service_type_prefixes' => ['2' => 'S'],
        ]);

        $prefix = CashierOrderNumberAllocator::resolveDiningPrefix($settings, [
            'dining_type_id' => 0,
            'order_type' => 2,
        ]);

        $this->assertSame('S', $prefix);
    }

    public function test_daily_period_uses_riyadh_calendar_day(): void
    {
        $settings = CashierOrderSettings::normalize(['reset_policy' => 'daily']);
        $period = CashierOrderNumberAllocator::periodKey($settings, []);

        $this->assertMatchesRegularExpression('/^daily:\d{8}$/', $period);
    }

    public function test_never_reset_keeps_one_period(): void
    {
        $settings = CashierOrderSettings::normalize(['reset_policy' => 'never']);

        $this->assertSame('never', CashierOrderNumberAllocator::periodKey($settings, []));
    }
}
