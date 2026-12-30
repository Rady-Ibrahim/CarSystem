<?php

namespace Tests\Feature\Seeders;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\CarModel;
use App\Domain\Geo\Models\Area;
use App\Domain\Geo\Models\Governorate;
use Database\Seeders\BrandSeeder;
use Database\Seeders\GeoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_seeders_update_existing_rows_without_duplicating_or_deleting_data(): void
    {
        $this->seed([GeoSeeder::class, BrandSeeder::class]);

        $brand = Brand::query()->where('slug', 'toyota')->firstOrFail();
        $governorate = Governorate::query()->where('slug', 'cairo')->firstOrFail();
        $expectedBrandName = $brand->name_en;
        $expectedGovernorateName = $governorate->name_en;
        $counts = [
            Brand::query()->count(),
            CarModel::query()->count(),
            Governorate::query()->count(),
            Area::query()->count(),
        ];

        $brand->update(['name_en' => 'Stale brand', 'is_active' => false]);
        $governorate->update(['name_en' => 'Stale governorate', 'is_active' => false]);

        $this->seed([GeoSeeder::class, BrandSeeder::class]);

        $this->assertSame($counts, [
            Brand::query()->count(),
            CarModel::query()->count(),
            Governorate::query()->count(),
            Area::query()->count(),
        ]);
        $this->assertDatabaseHas('brands', [
            'id' => $brand->id,
            'name_en' => $expectedBrandName,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('governorates', [
            'id' => $governorate->id,
            'name_en' => $expectedGovernorateName,
            'is_active' => true,
        ]);
    }
}
