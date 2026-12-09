<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FranchiseVisitCustomItem extends Model
{
    protected $table = 'franchise_visit_custom_items';

    protected $guarded = ['id'];

    protected $casts = [
        'is_critical' => 'bool',
        'requires_note' => 'bool',
    ];

    public function list(): BelongsTo
    {
        return $this->belongsTo(FranchiseVisitCustomList::class, 'list_id');
    }

    /**
     * @return array{id: int, label_ar: string, label_en: string, is_critical: bool, requires_note: bool}
     */
    public function toCatalogArray(): array
    {
        return [
            'id' => (int) $this->id,
            'label_ar' => (string) $this->label_ar,
            'label_en' => (string) ($this->label_en ?: $this->label_ar),
            'is_critical' => (bool) $this->is_critical,
            'requires_note' => (bool) $this->requires_note,
        ];
    }
}
