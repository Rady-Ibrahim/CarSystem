<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\CarModel;
use App\Domain\Search\SearchTextNormalizer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class BrandSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array<int, array<string, mixed>> $data */
        $data = require database_path('data/brands.php');

        foreach ($data as $index => $item) {
            $brandSlug = (string) ($item['slug'] ?? (Str::slug((string) $item['name_en']) ?: 'brand-'.$index));

            $brand = Brand::query()->updateOrCreate(
                ['slug' => $brandSlug],
                [
                    'name_ar' => $item['name_ar'],
                    'name_en' => $item['name_en'] ?? null,
                    'name_key' => SearchTextNormalizer::normalize((string) $item['name_ar']),
                    'aliases' => array_values((array) ($item['aliases'] ?? [])),
                    'is_popular' => (bool) ($item['is_popular'] ?? false),
                    'is_active' => (bool) ($item['is_active'] ?? true),
                    'sort_order' => (int) ($item['sort_order'] ?? $index),
                ],
            );

            foreach (($item['models'] ?? []) as $modelIndex => $model) {
                $modelName = is_array($model) ? (string) $model['name_ar'] : (string) $model;
                $modelData = is_array($model) ? $model : [];
                $modelNameEn = $modelData['name_en'] ?? $modelName;
                $slug = $brandSlug.'-'.(Str::slug($modelNameEn) ?: 'model-'.$modelIndex);

                CarModel::query()->updateOrCreate(
                    ['brand_id' => $brand->id, 'name_key' => SearchTextNormalizer::normalize($modelName)],
                    [
                        'name_ar' => $modelName,
                        'name_en' => $modelNameEn,
                        'slug' => $slug,
                        'aliases' => array_values((array) ($modelData['aliases'] ?? [])),
                        'year_start' => $modelData['year_start'] ?? 1990,
                        'year_end' => $modelData['year_end'] ?? null,
                        'is_active' => (bool) ($modelData['is_active'] ?? true),
                        'sort_order' => (int) ($modelData['sort_order'] ?? $modelIndex),
                    ],
                );
            }
        }
    }
}
