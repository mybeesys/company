<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FranchiseVisitCustomList extends Model
{
    protected $table = 'franchise_visit_custom_lists';

    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'bool',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(FranchiseVisitCustomItem::class, 'list_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return array{id: int, title_ar: string, title_en: string, items: list<array<string, mixed>>}
     */
    public function toCatalogArray(): array
    {
        return [
            'id' => (int) $this->id,
            'title_ar' => (string) $this->title_ar,
            'title_en' => (string) ($this->title_en ?: $this->title_ar),
            'host_list_id' => $this->host_list_id ? (string) $this->host_list_id : null,
            'items' => $this->items->map(fn (FranchiseVisitCustomItem $item) => $item->toCatalogArray())->all(),
        ];
    }
}
