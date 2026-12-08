<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Collection;
use Modules\Accounting\Support\CashFlowCoaFingerprint;
use PHPUnit\Framework\TestCase;

class CashFlowCoaFingerprintTest extends TestCase
{
    public function test_default_like_when_most_signature_gls_present(): void
    {
        $accounts = new Collection();
        foreach (CashFlowCoaFingerprint::SIGNATURE_GLS as $gl) {
            $accounts->push((object) ['id' => strlen($gl), 'gl_code' => $gl, 'name_ar' => $gl, 'name_en' => $gl]);
        }

        $result = CashFlowCoaFingerprint::analyze($accounts);

        $this->assertTrue($result['is_default_like']);
        $this->assertSame(1.0, $result['match_ratio']);
        $this->assertSame([], $result['missing']);
    }

    public function test_custom_when_signature_gls_missing(): void
    {
        $accounts = new Collection([
            (object) ['id' => 1, 'gl_code' => '1000', 'name_ar' => 'نقد', 'name_en' => 'Cash'],
            (object) ['id' => 2, 'gl_code' => '2000', 'name_ar' => 'دائنون', 'name_en' => 'AP'],
        ]);

        $result = CashFlowCoaFingerprint::analyze($accounts);

        $this->assertFalse($result['is_default_like']);
        $this->assertLessThan(0.65, $result['match_ratio']);
        $this->assertNotEmpty($result['missing']);
    }
}
