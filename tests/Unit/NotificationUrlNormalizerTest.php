<?php

namespace Tests\Unit;

use Modules\General\Support\NotificationUrlNormalizer;
use PHPUnit\Framework\TestCase;

class NotificationUrlNormalizerTest extends TestCase
{
    public function test_rewrites_legacy_journal_entry_index(): void
    {
        $this->assertSame(
            'https://arora.mybeesystem.net/journal-entry-index',
            NotificationUrlNormalizer::normalize('https://arora.mybeesystem.net/journal-entry')
        );
    }

    public function test_rewrites_legacy_employee_show_path(): void
    {
        $this->assertSame(
            'https://arora.mybeesystem.net/employee/show/42',
            NotificationUrlNormalizer::normalize('https://arora.mybeesystem.net/employee/42')
        );

        $this->assertSame(
            '/employee/show/7',
            NotificationUrlNormalizer::normalize('/employee/7')
        );
    }

    public function test_does_not_rewrite_valid_employee_paths(): void
    {
        $this->assertSame(
            '/employee/show/42',
            NotificationUrlNormalizer::normalize('/employee/show/42')
        );
        $this->assertSame(
            '/employee/42/edit',
            NotificationUrlNormalizer::normalize('/employee/42/edit')
        );
        $this->assertSame(
            '/employee',
            NotificationUrlNormalizer::normalize('/employee')
        );
    }

    public function test_rewrites_financial_years_json_index_to_settings_tab(): void
    {
        $this->assertSame(
            'https://arora.mybeesystem.net/accounting-settings?tab=financial-year',
            NotificationUrlNormalizer::normalize('https://arora.mybeesystem.net/accounting/financial-years')
        );

        $this->assertSame(
            '/accounting-settings?tab=financial-year',
            NotificationUrlNormalizer::normalize('/accounting/financial-years/')
        );
    }

    public function test_does_not_rewrite_financial_year_subpaths(): void
    {
        $url = '/accounting/financial-years/3/view';
        $this->assertSame($url, NotificationUrlNormalizer::normalize($url));

        $periodUrl = '/accounting/financial-years/periods/9/view';
        $this->assertSame($periodUrl, NotificationUrlNormalizer::normalize($periodUrl));
    }

    public function test_preserves_unrelated_urls(): void
    {
        $url = 'https://arora.mybeesystem.net/invoices';
        $this->assertSame($url, NotificationUrlNormalizer::normalize($url));
    }

    public function test_null_and_empty(): void
    {
        $this->assertNull(NotificationUrlNormalizer::normalize(null));
        $this->assertNull(NotificationUrlNormalizer::normalize(''));
    }
}
