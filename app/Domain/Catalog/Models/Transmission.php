<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Services\FlushesCatalogCache;
use Illuminate\Database\Eloquent\Model;

class Transmission extends Model
{
    use FlushesCatalogCache;

    protected $table = 'transmissions';

    protected $fillable = ['name_ar', 'name_en', 'slug', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
