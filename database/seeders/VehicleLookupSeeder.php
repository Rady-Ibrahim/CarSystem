<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\BodyType;
use App\Domain\Catalog\Models\Color;
use App\Domain\Catalog\Models\FuelType;
use App\Domain\Catalog\Models\ListingCondition;
use App\Domain\Catalog\Models\Transmission;
use Illuminate\Database\Seeder;

class VehicleLookupSeeder extends Seeder
{
    public function run(): void
    {
        $colors = [
            ['white', 'أبيض', 'White', '#FFFFFF'],
            ['black', 'أسود', 'Black', '#111111'],
            ['silver', 'فضي', 'Silver', '#C0C0C0'],
            ['gray', 'رمادي', 'Gray', '#808080'],
            ['red', 'أحمر', 'Red', '#C8102E'],
            ['blue', 'أزرق', 'Blue', '#0057B8'],
            ['brown', 'بني', 'Brown', '#6B4423'],
            ['beige', 'بيج', 'Beige', '#D9C7A3'],
            ['gold', 'ذهبي', 'Gold', '#C9A227'],
            ['green', 'أخضر', 'Green', '#1E7A3C'],
            ['yellow', 'أصفر', 'Yellow', '#F2C200'],
            ['orange', 'برتقالي', 'Orange', '#F07818'],
            ['other', 'أخرى', 'Other', null],
        ];

        foreach ($colors as $i => [$slug, $ar, $en, $hex]) {
            Color::query()->updateOrCreate(['slug' => $slug], [
                'name_ar' => $ar, 'name_en' => $en, 'hex_code' => $hex, 'is_active' => true, 'sort_order' => $i,
            ]);
        }

        $bodyTypes = [
            ['sedan', 'سيدان', 'Sedan'], ['hatchback', 'هاتشباك', 'Hatchback'],
            ['suv', 'SUV', 'SUV'], ['crossover', 'كروس أوفر', 'Crossover'],
            ['pickup', 'بيك أب', 'Pickup'], ['van', 'فان', 'Van'],
            ['coupe', 'كوبيه', 'Coupe'], ['convertible', 'كابريوليه', 'Convertible'],
            ['wagon', 'ستيشن', 'Wagon'], ['bus', 'أتوبيس', 'Bus'], ['truck', 'شاحنة', 'Truck'],
            ['other', 'أخرى', 'Other'],
        ];

        foreach ($bodyTypes as $i => [$slug, $ar, $en]) {
            BodyType::query()->updateOrCreate(['slug' => $slug], [
                'name_ar' => $ar, 'name_en' => $en, 'is_active' => true, 'sort_order' => $i,
            ]);
        }

        $fuelTypes = [
            ['petrol', 'بنزين', 'Petrol'], ['diesel', 'ديزل', 'Diesel'],
            ['hybrid', 'هجين', 'Hybrid'], ['electric', 'كهرباء', 'Electric'],
            ['natural_gas', 'غاز طبيعي', 'Natural Gas'],
        ];

        foreach ($fuelTypes as $i => [$slug, $ar, $en]) {
            FuelType::query()->updateOrCreate(['slug' => $slug], [
                'name_ar' => $ar, 'name_en' => $en, 'is_active' => true, 'sort_order' => $i,
            ]);
        }

        $transmissions = [
            ['manual', 'مانيوال', 'Manual'], ['automatic', 'أوتوماتيك', 'Automatic'],
            ['cvt', 'CVT', 'CVT'], ['dct', 'DCT', 'DCT'],
        ];

        foreach ($transmissions as $i => [$slug, $ar, $en]) {
            Transmission::query()->updateOrCreate(['slug' => $slug], [
                'name_ar' => $ar, 'name_en' => $en, 'is_active' => true, 'sort_order' => $i,
            ]);
        }

        $conditions = [
            ['new', 'جديدة', 'New'], ['excellent', 'ممتازة', 'Excellent'],
            ['good', 'جيدة', 'Good'], ['fair', 'مقبولة', 'Fair'],
            ['needs_work', 'تحتاج صيانة', 'Needs Work'],
        ];

        foreach ($conditions as $i => [$slug, $ar, $en]) {
            ListingCondition::query()->updateOrCreate(['slug' => $slug], [
                'name_ar' => $ar, 'name_en' => $en, 'is_active' => true, 'sort_order' => $i,
            ]);
        }
    }
}
