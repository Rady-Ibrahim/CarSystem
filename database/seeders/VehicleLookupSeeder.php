<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\BodyType;
use App\Domain\Catalog\Models\Color;
use App\Domain\Catalog\Models\FuelType;
use App\Domain\Catalog\Models\ListingCondition;
use App\Domain\Catalog\Models\Transmission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

class VehicleLookupSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array<string, array<int, array<string, mixed>>> $data */
        $data = require database_path('data/vehicle_lookups.php');

        $map = [
            'colors' => Color::class,
            'body_types' => BodyType::class,
            'fuel_types' => FuelType::class,
            'transmissions' => Transmission::class,
            'conditions' => ListingCondition::class,
        ];

        foreach ($map as $key => $modelClass) {
            foreach (($data[$key] ?? []) as $index => $item) {
                /** @var class-string<Model> $modelClass */
                $attributes = [
                    'name_ar' => $item['name_ar'],
                    'name_en' => $item['name_en'] ?? null,
                    'is_active' => (bool) ($item['is_active'] ?? true),
                    'sort_order' => (int) ($item['sort_order'] ?? $index),
                ];

                if ($modelClass === Color::class) {
                    $attributes['hex_code'] = $item['hex_code'] ?? null;
                }

                $modelClass::query()->updateOrCreate(
                    ['slug' => $item['slug']],
                    $attributes,
                );
            }
        }
    }
}
