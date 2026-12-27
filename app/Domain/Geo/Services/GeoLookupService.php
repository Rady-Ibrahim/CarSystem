<?php

namespace App\Domain\Geo\Services;

use App\Domain\Catalog\Models\ListingCondition;
use App\Domain\Catalog\Models\BodyType;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\CarModel;
use App\Domain\Catalog\Models\Color;
use App\Domain\Catalog\Models\FuelType;
use App\Domain\Catalog\Models\Transmission;
use App\Domain\Catalog\Services\CatalogCache;
use App\Domain\Geo\Models\Area;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Search\SearchTextNormalizer;
use Illuminate\Support\Facades\Cache;

class GeoLookupService
{
    private const TTL_SECONDS = 3600;

    public function __construct(private readonly CatalogCache $cache)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function governorates(): array
    {
        return Cache::remember('lookups.governorates', self::TTL_SECONDS, function (): array {
            return Governorate::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'name_en', 'slug'])
                ->map(fn (Governorate $g) => [
                    'id' => $g->id,
                    'name_ar' => $g->name_ar,
                    'name_en' => $g->name_en,
                    'slug' => $g->slug,
                ])
                ->all();
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function areas(?int $governorateId = null): array
    {
        $areas = Cache::remember('lookups.areas', self::TTL_SECONDS, function (): array {
            return Area::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name_ar')
                ->get(['id', 'governorate_id', 'name_ar', 'name_en'])
                ->map(fn (Area $a) => [
                    'id' => $a->id,
                    'governorate_id' => $a->governorate_id,
                    'name_ar' => $a->name_ar,
                    'name_en' => $a->name_en,
                ])
                ->all();
        });

        if ($governorateId !== null) {
            $areas = array_values(array_filter(
                $areas,
                fn (array $area) => (int) $area['governorate_id'] === $governorateId,
            ));
        }

        return $areas;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function brands(?string $query = null, bool $popular = false): array
    {
        $brands = Cache::remember('lookups.brands', self::TTL_SECONDS, function (): array {
            return Brand::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'name_en', 'name_key', 'slug', 'aliases', 'logo_path', 'is_popular'])
                ->map(fn (Brand $b) => [
                    'id' => $b->id,
                    'name_ar' => $b->name_ar,
                    'name_en' => $b->name_en,
                    'name_key' => $b->name_key,
                    'slug' => $b->slug,
                    'aliases' => $b->aliases ?? [],
                    'logo_path' => $b->logo_path,
                    'is_popular' => (bool) $b->is_popular,
                ])
                ->all();
        });

        if ($popular) {
            $brands = array_values(array_filter($brands, fn (array $brand) => $brand['is_popular']));
        }

        if ($query !== null && trim($query) !== '') {
            $needle = SearchTextNormalizer::normalize($query);

            if ($needle === '') {
                return [];
            }

            $brands = array_values(array_filter($brands, function (array $brand) use ($needle): bool {
                if (str_starts_with((string) $brand['name_key'], $needle)) {
                    return true;
                }

                foreach ($brand['aliases'] as $alias) {
                    if (str_starts_with(SearchTextNormalizer::normalize((string) $alias), $needle)) {
                        return true;
                    }
                }

                return false;
            }));
        }

        return array_map(function (array $brand): array {
            unset($brand['name_key'], $brand['aliases']);

            return $brand;
        }, $brands);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function models(?int $brandId = null, ?int $year = null): array
    {
        $models = Cache::remember('lookups.models', self::TTL_SECONDS, function (): array {
            return CarModel::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name_ar')
                ->get(['id', 'brand_id', 'name_ar', 'name_en', 'slug', 'year_start', 'year_end'])
                ->map(fn (CarModel $m) => [
                    'id' => $m->id,
                    'brand_id' => $m->brand_id,
                    'name_ar' => $m->name_ar,
                    'name_en' => $m->name_en,
                    'slug' => $m->slug,
                    'year_start' => $m->year_start,
                    'year_end' => $m->year_end,
                ])
                ->all();
        });

        if ($brandId !== null) {
            $models = array_values(array_filter(
                $models,
                fn (array $model) => (int) $model['brand_id'] === $brandId,
            ));
        }

        if ($year !== null) {
            $models = array_values(array_filter($models, function (array $model) use ($year): bool {
                $startOk = $model['year_start'] === null || $year >= (int) $model['year_start'];
                $endOk = $model['year_end'] === null || $year <= (int) $model['year_end'];

                return $startOk && $endOk;
            }));
        }

        return $models;
    }

    /**
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return Cache::remember('lookups.options', self::TTL_SECONDS, function (): array {
            $map = function ($rows): array {
                return $rows->map(fn ($row) => [
                    'id' => $row->id,
                    'name_ar' => $row->name_ar,
                    'name_en' => $row->name_en,
                    'slug' => $row->slug,
                    'hex_code' => $row->hex_code ?? null,
                ])->all();
            };

            $yearMin = (int) config('listings.year_min', 1980);
            $yearMax = now()->year + (int) config('listings.year_max_offset', 1);

            return [
                'colors' => $map(Color::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name_ar')->get()),
                'body_types' => $map(BodyType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name_ar')->get()),
                'fuel_types' => $map(FuelType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name_ar')->get()),
                'transmissions' => $map(Transmission::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name_ar')->get()),
                'listing_conditions' => $map(ListingCondition::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name_ar')->get()),
                'year_range' => [$yearMin, $yearMax],
                'price_range' => config('listings.price_range', [0, 10000000]),
            ];
        });
    }
}
