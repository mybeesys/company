<?php

namespace Modules\Franchise\Models;

use Illuminate\Database\Eloquent\Model;

class FranchiseReferenceLink extends Model
{
    protected $table = 'franchise_reference_links';

    protected $guarded = ['id'];

    protected $casts = [
        'meta' => 'array',
    ];

    public function franchise()
    {
        return $this->belongsTo(FranchiseCompanies::class, 'franchise_id');
    }
}
