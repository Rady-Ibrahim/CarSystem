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
        $data = [
            ['تويوتا', 'Toyota', ['toyota', 'تويوتا'], true, ['كورولا', 'ياريس', 'كامري', 'راف فور', 'لاند كروزر', 'هايلوكس', 'أفالون']],
            ['هيونداي', 'Hyundai', ['hyundai', 'هيونداى'], true, ['إلنترا', 'أكسنت', 'توسان', 'سنتافي', 'سيراتو', 'كريتا', 'i10', 'i20']],
            ['كيا', 'Kia', ['kia'], true, ['سيراتو', 'سبورتاج', 'ريو', 'سول', 'كارنيفال', 'بيجاس', 'سيدونا']],
            ['نيسان', 'Nissan', ['nissan'], true, ['صني', 'قشقاي', 'التيما', 'اكستريل', 'باترول', 'نافارا', 'جوك']],
            ['شيفروليه', 'Chevrolet', ['chevrolet', 'شفروليه', 'شيفرولية'], true, ['أوبترا', 'لانوس', 'افيو', 'كروز', 'كابتيفا', 'تريل بليزر', 'ماليبو']],
            ['فولكس فاجن', 'Volkswagen', ['volkswagen', 'vw', 'فولكس'], true, ['جولف', 'باسات', 'تيجوان', 'بولو', 'جيتا', 'توران']],
            ['مرسيدس', 'Mercedes-Benz', ['mercedes', 'benz', 'مرسيدس بنز'], true, ['C180', 'E200', 'A200', 'GLC', 'S500', 'CLA', 'GLE']],
            ['بي إم دبليو', 'BMW', ['bmw', 'بي ام'], true, ['320i', '520i', 'X3', 'X5', 'X1', '730i']],
            ['ميتسوبيشي', 'Mitsubishi', ['mitsubishi', 'ميتسوبيشى'], true, ['لانسر', 'أتراج', 'إكليبس', 'باجيرو', 'L200']],
            ['هوندا', 'Honda', ['honda'], true, ['سيفيك', 'سيتي', 'CR-V', 'أكورد', 'HR-V']],
            ['فيات', 'Fiat', ['fiat'], true, ['تيبو', 'لينيا', 'بونتو', 'شاهين', 'Siena']],
            ['رينو', 'Renault', ['renault'], true, ['لوجان', 'سانديرو', 'داستر', 'كابتشر', 'ميجان', 'كليو']],
            ['بيجو', 'Peugeot', ['peugeot'], false, ['301', '2008', '3008', '5008', 'بارتنر']],
            ['سكودا', 'Skoda', ['skoda'], true, ['أوكتافيا', 'فابيا', 'سوبيرب', 'كودياك', 'كاروك']],
            ['أوبل', 'Opel', ['opel'], false, ['أسترا', 'كورسا', 'إنسيجنيا', 'موكا']],
            ['فورد', 'Ford', ['ford'], false, ['فوكاس', 'فييستا', 'إيكوسبورت', 'إكسبلورر', 'توروس']],
            ['شيري', 'Chery', ['chery', 'شيرى'], true, ['تيجو 4', 'تيجو 7', 'تيجو 8', 'أريزو 5', 'أريزو 6']],
            ['جيلي', 'Geely', ['geely', 'جيلى'], true, ['إمجراند', 'كولراي', 'أزكارا', 'توجيلا', 'أوكافانجو']],
            ['إم جي', 'MG', ['mg', 'ام جي'], true, ['MG5', 'MG6', 'ZS', 'RX5', 'HS']],
            ['بي واي دي', 'BYD', ['byd', 'بي واى دى'], true, ['F3', 'S5', 'F7', 'أتو 3', 'هان']],
            ['سوزوكي', 'Suzuki', ['suzuki'], false, ['سويفت', 'ديزاير', 'فيتارا', 'إرتيجا', 'ألتو']],
            ['مازدا', 'Mazda', ['mazda'], false, ['مازدا 3', 'مازدا 6', 'CX-5', 'CX-3']],
            ['أودي', 'Audi', ['audi'], false, ['A3', 'A4', 'A6', 'Q3', 'Q5', 'Q7']],
            ['جاك', 'JAC', ['jac', 'جاك'], false, ['J4', 'J5', 'J7', 'S3', 'T6']],
            ['سيات', 'Seat', ['seat'], false, ['ليون', 'أرونا', 'أتيكا', 'إبيزا']],
            ['دودج', 'Dodge', ['dodge'], false, ['شارجر', 'تشالنجر', 'دورانجو', 'جورني']],
            ['جيب', 'Jeep', ['jeep'], false, ['رينيجيد', 'شيروكي', 'جراند شيروكي', 'رانجلر', 'كومباس']],
            ['لاند روفر', 'Land Rover', ['land rover', 'رينج روفر'], false, ['رينج روفر', 'إيفوك', 'ديسكفري', 'سبورت']],
            ['بورش', 'Porsche', ['porsche'], false, ['كايين', 'ماكان', 'باناميرا', '911']],
            ['لكزس', 'Lexus', ['lexus'], false, ['ES', 'IS', 'RX', 'NX', 'LX']],
        ];

        foreach ($data as $index => [$nameAr, $nameEn, $aliases, $popular, $models]) {
            $brand = Brand::query()->updateOrCreate(
                ['slug' => Str::slug($nameEn) ?: 'brand-'.$index],
                [
                    'name_ar' => $nameAr,
                    'name_en' => $nameEn,
                    'name_key' => SearchTextNormalizer::normalize($nameAr),
                    'aliases' => $aliases,
                    'is_popular' => $popular,
                    'is_active' => true,
                    'sort_order' => $index,
                ],
            );

            foreach ($models as $modelIndex => $modelName) {
                $slug = (Str::slug($nameEn) ?: 'brand-'.$index).'-'.(Str::slug($modelName) ?: 'model-'.$modelIndex);

                CarModel::query()->updateOrCreate(
                    ['brand_id' => $brand->id, 'name_key' => SearchTextNormalizer::normalize($modelName)],
                    [
                        'name_ar' => $modelName,
                        'name_en' => $modelName,
                        'slug' => $slug,
                        'aliases' => [],
                        'year_start' => 1990,
                        'year_end' => null,
                        'is_active' => true,
                        'sort_order' => $modelIndex,
                    ],
                );
            }
        }
    }
}
