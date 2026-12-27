<?php

namespace App\Domain\Catalog\Services;

trait FlushesCatalogCache
{
    public static function bootFlushesCatalogCache(): void
    {
        static::saved(static fn () => app(CatalogCache::class)->flush());
        static::deleted(static fn () => app(CatalogCache::class)->flush());
    }
}
