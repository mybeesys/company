<?php

declare(strict_types=1);

namespace Tests\Unit;

use Modules\Accounting\Models\CashFlowLineMap;
use PHPUnit\Framework\TestCase;

class CashFlowLineMapModelTest extends TestCase
{
    public function test_normalized_account_ids_filters_and_uniques(): void
    {
        $map = new CashFlowLineMap;
        $map->account_ids = ['10', 10, '0', 22, null, 'x'];

        $this->assertSame([10, 22], $map->normalizedAccountIds());
    }
}
