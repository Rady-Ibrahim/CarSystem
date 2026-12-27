<?php

namespace Database\Seeders;

use App\Domain\Geo\Models\Area;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Search\SearchTextNormalizer;
use Illuminate\Database\Seeder;

class GeoSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array<int, array<string, mixed>> $data */
        $data = require database_path('data/governorates.php');

        foreach ($data as $govIndex => $governorate) {
            $gov = Governorate::query()->updateOrCreate(
                ['slug' => $governorate['slug']],
                [
                    'name_ar' => $governorate['name_ar'],
                    'name_en' => $governorate['name_en'] ?? null,
                    'is_active' => (bool) ($governorate['is_active'] ?? true),
                    'sort_order' => (int) ($governorate['sort_order'] ?? $govIndex),
                ],
            );

            foreach (($governorate['areas'] ?? []) as $areaIndex => $area) {
                $areaName = is_array($area) ? (string) $area['name_ar'] : (string) $area;
                $areaNameEn = is_array($area) ? ($area['name_en'] ?? null) : null;

                Area::query()->updateOrCreate(
                    [
                        'governorate_id' => $gov->id,
                        'name_key' => SearchTextNormalizer::normalize($areaName),
                    ],
                    [
                        'name_ar' => $areaName,
                        'name_en' => $areaNameEn !== '' ? $areaNameEn : null,
                        'is_active' => true,
                        'sort_order' => $areaIndex,
                    ],
                );
            }
        }
    }
}
