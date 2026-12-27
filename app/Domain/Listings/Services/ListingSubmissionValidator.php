<?php

namespace App\Domain\Listings\Services;

use App\Domain\Admin\Services\SettingsService;
use App\Domain\Catalog\Models\BodyType;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\CarModel;
use App\Domain\Catalog\Models\Color;
use App\Domain\Catalog\Models\FuelType;
use App\Domain\Catalog\Models\ListingCondition;
use App\Domain\Catalog\Models\Transmission;
use App\Domain\Geo\Models\Area;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Listings\Models\Listing;
use App\Domain\Media\Enums\ImageProcessingStatus;

class ListingSubmissionValidator
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    /**
     * @return array<string, array<int, string>>
     */
    public function errors(Listing $listing): array
    {
        $listing->load(['images', 'brand', 'model', 'governorate', 'area']);

        $errors = [];
        $required = [
            'brand_id' => 'الماركة مطلوبة.',
            'model_id' => 'الموديل مطلوب.',
            'governorate_id' => 'المحافظة مطلوبة.',
            'area_id' => 'المنطقة مطلوبة.',
            'color_id' => 'اللون مطلوب.',
            'body_type_id' => 'نوع الشاسيه مطلوب.',
            'fuel_type_id' => 'نوع الوقود مطلوب.',
            'transmission_id' => 'ناقل الحركة مطلوب.',
            'condition_id' => 'الحالة مطلوبة.',
            'year' => 'سنة الصنع مطلوبة.',
            'price' => 'السعر مطلوب.',
            'mileage' => 'العداد مطلوب.',
            'title' => 'العنوان مطلوب.',
            'description' => 'الوصف مطلوب.',
        ];

        foreach ($required as $field => $message) {
            if ($listing->getAttribute($field) === null || $listing->getAttribute($field) === '') {
                $errors[$field][] = $message;
            }
        }

        $title = trim((string) $listing->title);
        if ($title !== '' && (mb_strlen($title) < (int) config('listings.title_min', 5) || mb_strlen($title) > (int) config('listings.title_max', 150))) {
            $errors['title'][] = 'العنوان يجب أن يكون بين 5 و150 حرفاً.';
        }

        $description = trim((string) $listing->description);
        if ($description !== '' && (mb_strlen($description) < (int) config('listings.description_min', 20) || mb_strlen($description) > (int) config('listings.description_max', 5000))) {
            $errors['description'][] = 'الوصف يجب أن يكون بين 20 و5000 حرف.';
        }

        $yearMin = (int) config('listings.year_min', 1980);
        $yearMax = now()->year + (int) config('listings.year_max_offset', 1);
        if ($listing->year !== null && ($listing->year < $yearMin || $listing->year > $yearMax)) {
            $errors['year'][] = "سنة الصنع يجب أن تكون بين {$yearMin} و{$yearMax}.";
        }

        if ($listing->price !== null && (float) $listing->price <= 0) {
            $errors['price'][] = 'السعر يجب أن يكون أكبر من صفر.';
        }

        if ($listing->mileage !== null && ($listing->mileage < 0 || $listing->mileage > (int) config('listings.mileage_max', 2000000))) {
            $errors['mileage'][] = 'قيمة العداد غير صحيحة.';
        }

        if ($listing->brand_id !== null && ! Brand::query()->whereKey($listing->brand_id)->where('is_active', true)->exists()) {
            $errors['brand_id'][] = 'الماركة المختارة غير متاحة.';
        }

        if ($listing->model_id !== null && $listing->brand_id !== null) {
            $model = CarModel::query()->whereKey($listing->model_id)->where('is_active', true)->first();
            if (! $model || (int) $model->brand_id !== (int) $listing->brand_id) {
                $errors['model_id'][] = 'الموديل المختار لا يتبع الماركة.';
            } elseif ($listing->year !== null) {
                if (($model->year_start !== null && $listing->year < $model->year_start) || ($model->year_end !== null && $listing->year > $model->year_end)) {
                    $errors['year'][] = 'سنة الصنع خارج نطاق الموديل المختار.';
                }
            }
        }

        if ($listing->governorate_id !== null && ! Governorate::query()->whereKey($listing->governorate_id)->where('is_active', true)->exists()) {
            $errors['governorate_id'][] = 'المحافظة المختارة غير متاحة.';
        }

        if ($listing->area_id !== null && $listing->governorate_id !== null) {
            $area = Area::query()->whereKey($listing->area_id)->where('is_active', true)->first();
            if (! $area || (int) $area->governorate_id !== (int) $listing->governorate_id) {
                $errors['area_id'][] = 'المنطقة المختارة لا تتبع المحافظة.';
            }
        }

        $lookups = [
            'color_id' => [Color::class, 'اللون المختار غير متاح.'],
            'body_type_id' => [BodyType::class, 'نوع الشاسيه المختار غير متاح.'],
            'fuel_type_id' => [FuelType::class, 'نوع الوقود المختار غير متاح.'],
            'transmission_id' => [Transmission::class, 'ناقل الحركة المختار غير متاح.'],
            'condition_id' => [ListingCondition::class, 'الحالة المختارة غير متاحة.'],
        ];

        foreach ($lookups as $field => [$modelClass, $message]) {
            $value = $listing->getAttribute($field);
            if ($value !== null && ! $modelClass::query()->whereKey($value)->where('is_active', true)->exists()) {
                $errors[$field][] = $message;
            }
        }

        $readyImages = $listing->images->where('processing_status', ImageProcessingStatus::Ready);
        $limits = $this->settings->all();
        $min = (int) ($limits['images_min'] ?? config('listings.limits.images_min', 5));
        $max = (int) ($limits['images_max'] ?? config('listings.limits.images_max', 15));

        if ($readyImages->count() < $min) {
            $errors['images'][] = "يجب إضافة {$min} صور جاهزة على الأقل قبل إرسال الإعلان للمراجعة.";
        }

        if ($readyImages->count() > $max) {
            $errors['images'][] = "الحد الأقصى للصور هو {$max} صورة.";
        }

        if (! $readyImages->contains(fn ($image) => (bool) $image->is_primary)) {
            $errors['primary_image'][] = 'يجب تعيين صورة رئيسية جاهزة.';
        }

        return $errors;
    }

    public function passes(Listing $listing): bool
    {
        return $this->errors($listing) === [];
    }
}
