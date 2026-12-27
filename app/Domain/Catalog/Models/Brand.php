<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Services\FlushesCatalogCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    use FlushesCatalogCache;

    protected $fillable = [
        'name_ar',
        'name_en',
        'name_key',
        'slug',
        'aliases',
        'logo_path',
        'is_popular',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'aliases' => 'array',
            'is_popular' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function models(): HasMany
    {
        return $this->hasMany(CarModel::class);
    }
}
