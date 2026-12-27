<?php

namespace App\Domain\Geo\Models;

use App\Domain\Catalog\Services\FlushesCatalogCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Area extends Model
{
    use FlushesCatalogCache;

    protected $fillable = [
        'governorate_id',
        'name_ar',
        'name_en',
        'name_key',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'governorate_id' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }
}
