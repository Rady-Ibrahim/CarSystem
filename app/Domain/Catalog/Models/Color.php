<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Services\FlushesCatalogCache;
use Illuminate\Database\Eloquent\Model;

class Color extends Model
{
    use FlushesCatalogCache;

    protected $fillable = ['name_ar', 'name_en', 'slug', 'hex_code', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
