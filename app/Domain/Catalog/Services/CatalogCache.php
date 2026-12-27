<?php

namespace App\Domain\Catalog\Services;

use Illuminate\Support\Facades\Cache;

class CatalogCache
{
    public const KEYS = [
        'lookups.governorates',
        'lookups.areas',
        'lookups.brands',
        'lookups.models',
        'lookups.options',
    ];

    public function flush(): void
    {
        foreach (self::KEYS as $key) {
            Cache::forget($key);
        }
    }
}
