<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Services\FlushesCatalogCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarModel extends Model
{
    use FlushesCatalogCache;

    protected $table = 'car_models';

    protected $fillable = [
        'brand_id',
        'name_ar',
        'name_en',
        'name_key',
        'slug',
        'aliases',
        'year_start',
        'year_end',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'brand_id' => 'integer',
            'aliases' => 'array',
            'year_start' => 'integer',
            'year_end' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
