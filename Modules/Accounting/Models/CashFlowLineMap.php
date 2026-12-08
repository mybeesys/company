<?php

declare(strict_types=1);

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tenant mapping: cash-flow statement line_key → root account ids.
 *
 * @property string $line_key
 * @property list<int>|array $account_ids
 */
class CashFlowLineMap extends Model
{
    protected $table = 'cash_flow_line_maps';

    protected $guarded = ['id'];

    protected $casts = [
        'account_ids' => 'array',
    ];

    /**
     * @return list<int>
     */
    public function normalizedAccountIds(): array
    {
        $ids = $this->account_ids ?? [];
        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }
}
