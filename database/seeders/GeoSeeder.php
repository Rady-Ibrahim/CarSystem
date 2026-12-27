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
        $data = [
            'cairo' => ['القاهرة', 'Cairo', ['مدينة نصر', 'المعادي', 'مصر الجديدة', 'حلوان', 'الشروق', 'الرحاب', 'العبور', 'شبرا']],
            'giza' => ['الجيزة', 'Giza', ['الدقي', 'المهندسين', 'الهرم', 'فيصل', '6 أكتوبر', 'الشيخ زايد', 'الحوامدية', 'البدرشين']],
            'alexandria' => ['الإسكندرية', 'Alexandria', ['سيدي جابر', 'العجمي', 'المنتزه', 'برج العرب', 'محرم بك', 'العصافرة']],
            'qalyubia' => ['القليوبية', 'Qalyubia', ['بنها', 'شبرا الخيمة', 'القناطر الخيرية', 'الخانكة', 'طوخ']],
            'dakahlia' => ['الدقهلية', 'Dakahlia', ['المنصورة', 'ميت غمر', 'دكرنس', 'بلقاس', 'طلخا']],
            'sharqia' => ['الشرقية', 'Sharqia', ['الزقازيق', 'بلبيس', 'العاشر من رمضان', 'منيا القمح', 'أبو حماد']],
            'gharbia' => ['الغربية', 'Gharbia', ['طنطا', 'المحلة الكبرى', 'كفر الزيات', 'زفتى', 'بسيون']],
            'monufia' => ['المنوفية', 'Monufia', ['شبين الكوم', 'منوف', 'أشمون', 'السادات', 'قويسنا']],
            'beheira' => ['البحيرة', 'Beheira', ['دمنهور', 'كفر الدوار', 'رشيد', 'إيتاي البارود', 'المحمودية']],
            'kafrelsheikh' => ['كفر الشيخ', 'Kafr El Sheikh', ['كفر الشيخ', 'دسوق', 'فوه', 'بيلا', 'سيدي سالم']],
            'damietta' => ['دمياط', 'Damietta', ['دمياط', 'رأس البر', 'فارسكور', 'عزبة البرج']],
            'portsaid' => ['بورسعيد', 'Port Said', ['بورسعيد', 'بورفؤاد', 'المناصرة']],
            'ismailia' => ['الإسماعيلية', 'Ismailia', ['الإسماعيلية', 'فايد', 'القنطرة شرق', 'القنطرة غرب']],
            'suez' => ['السويس', 'Suez', ['السويس', 'الأربعين', 'عتاقة', 'بور توفيق']],
            'northsinai' => ['شمال سيناء', 'North Sinai', ['العريش', 'بئر العبد', 'الشيخ زويد', 'رفح']],
            'southsinai' => ['جنوب سيناء', 'South Sinai', ['شرم الشيخ', 'دهب', 'نويبع', 'سانت كاترين']],
            'fayoum' => ['الفيوم', 'Fayoum', ['الفيوم', 'سنورس', 'إطسا', 'طامية']],
            'benisuef' => ['بني سويف', 'Beni Suef', ['بني سويف', 'الواسطى', 'ببا', 'الفشن', 'ناصر']],
            'minya' => ['المنيا', 'Minya', ['المنيا', 'ملوي', 'سمالوط', 'بني مزار', 'مغاغة']],
            'asyut' => ['أسيوط', 'Asyut', ['أسيوط', 'ديروط', 'منفلوط', 'أبنوب', 'الغنايم']],
            'sohag' => ['سوهاج', 'Sohag', ['سوهاج', 'طهطا', 'جرجا', 'أخميم', 'المنشاة']],
            'qena' => ['قنا', 'Qena', ['قنا', 'نجع حمادي', 'دشنا', 'قفط', 'أبو تشت']],
            'luxor' => ['الأقصر', 'Luxor', ['الأقصر', 'إسنا', 'أرمنت', 'البياضية']],
            'aswan' => ['أسوان', 'Aswan', ['أسوان', 'كوم أمبو', 'إدفو', 'دراو']],
            'redsea' => ['البحر الأحمر', 'Red Sea', ['الغردقة', 'سفاجا', 'القصير', 'مرسى علم', 'رأس غارب']],
            'newvalley' => ['الوادي الجديد', 'New Valley', ['الخارجة', 'الداخلة', 'الفرافرة', 'باريس']],
            'matrouh' => ['مطروح', 'Matrouh', ['مرسى مطروح', 'العلمين', 'الحمام', 'السلوم', 'سيوة']],
        ];

        $govIndex = 0;

        foreach ($data as $slug => [$nameAr, $nameEn, $areas]) {
            $gov = Governorate::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name_ar' => $nameAr,
                    'name_en' => $nameEn,
                    'is_active' => true,
                    'sort_order' => $govIndex++,
                ],
            );

            foreach ($areas as $areaIndex => $areaName) {
                Area::query()->updateOrCreate(
                    [
                        'governorate_id' => $gov->id,
                        'name_key' => SearchTextNormalizer::normalize($areaName),
                    ],
                    [
                        'name_ar' => $areaName,
                        'name_en' => null,
                        'is_active' => true,
                        'sort_order' => $areaIndex,
                    ],
                );
            }
        }
    }
}
