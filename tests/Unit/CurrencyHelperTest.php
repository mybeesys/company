<?php

namespace Tests\Unit;

use App\Helpers\CurrencyHelper;
use Tests\TestCase;

class CurrencyHelperTest extends TestCase
{
    public function test_display_uses_official_symbol_markup_instead_of_sar_or_riyal_text(): void
    {
        $unit = CurrencyHelper::get_format_currency();
        $formatted = CurrencyHelper::format_currency(1234.5);
        $accounting = CurrencyHelper::format_accounting_amount(-20);

        $this->assertSame('SAR', CurrencyHelper::isoCode());
        $this->assertSame("\u{20C1}", CurrencyHelper::symbolPlain());
        $this->assertStringContainsString('currency-symbol', $unit);
        $this->assertStringContainsString('<svg', $unit);
        $this->assertStringContainsString('1,234.50', $formatted);
        $this->assertStringContainsString('<svg', $formatted);
        $this->assertStringNotContainsString('SAR', $formatted);
        $this->assertStringNotContainsString('ريال', $formatted);
        $this->assertStringStartsWith('(20.00)', $accounting);
        $this->assertStringContainsString('<svg', $accounting);
    }

    public function test_plain_contexts_keep_the_unicode_sign(): void
    {
        $this->assertSame("\u{20C1}", CurrencyHelper::normalizeCurrencyDisplay('SAR'));
        $this->assertSame("\u{20C1}", CurrencyHelper::normalizeCurrencyDisplay('ريال'));
        $this->assertSame("\u{20C1}", CurrencyHelper::normalizeCurrencyDisplay(''));
    }

    public function test_print_svg_uses_a_fixed_fill(): void
    {
        $svg = CurrencyHelper::symbolSvg(true);

        $this->assertNotSame('', $svg);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('fill="#1a1a1a"', $svg);
        $this->assertStringNotContainsString('SAR', $svg);
    }
}
