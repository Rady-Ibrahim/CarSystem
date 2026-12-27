<?php

namespace Tests\Support;

use App\Domain\Auth\Enums\OtpPurpose;
use App\Domain\Auth\Models\OtpCode;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\PhoneNormalizer;
use App\Domain\Auth\Services\TokenService;
use App\Domain\Catalog\Models\BodyType;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\CarModel;
use App\Domain\Catalog\Models\Color;
use App\Domain\Catalog\Models\FuelType;
use App\Domain\Catalog\Models\ListingCondition;
use App\Domain\Catalog\Models\Transmission;
use App\Domain\Geo\Models\Area;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Enums\ListingType;
use App\Domain\Listings\Models\Listing;
use App\Domain\Media\Enums\ImageProcessingStatus;
use App\Domain\Media\Models\ListingImage;
use App\Domain\Search\SearchTextBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

trait BuildsListings
{
    /**
     * @return array<string, mixed>
     */
    protected function validPayload(): array
    {
        [$brand, $model, $governorate, $area] = $this->catalog();

        return [
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'governorate_id' => $governorate->id,
            'area_id' => $area->id,
            'color_id' => Color::query()->firstOrFail()->id,
            'body_type_id' => BodyType::query()->firstOrFail()->id,
            'fuel_type_id' => FuelType::query()->firstOrFail()->id,
            'transmission_id' => Transmission::query()->firstOrFail()->id,
            'condition_id' => ListingCondition::query()->firstOrFail()->id,
            'year' => min((int) now()->year, (int) ($model->year_end ?? now()->year)),
            'price' => 350000,
            'mileage' => 45000,
            'title' => 'تويوتا كورولا موديل حديث بحالة ممتازة',
            'description' => 'سيارة بحالة ممتازة، صيانة دورية، بدون حوادث، مكيف يعمل بشكل جيد جداً.',
            'plate_number' => 'ABC1234',
            'vin' => 'WVWZZZ1JZXW000001',
        ];
    }

    /**
     * @return array{0: Brand, 1: CarModel, 2: Governorate, 3: Area}
     */
    protected function catalog(): array
    {
        $brand = Brand::query()->whereHas('models')->firstOrFail();
        $model = $brand->models()->where('is_active', true)->firstOrFail();
        $governorate = Governorate::query()->whereHas('areas')->firstOrFail();
        $area = $governorate->areas()->where('is_active', true)->firstOrFail();

        return [$brand, $model, $governorate, $area];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeListing(User $owner, ListingStatus $status = ListingStatus::Published, array $overrides = []): Listing
    {
        $attributes = array_merge($this->validPayload(), $overrides);

        $listing = new Listing;
        $listing->user_id = $owner->id;
        $listing->type = ListingType::Car;
        $listing->status = $status;
        $listing->content_version = 1;

        foreach (['brand_id', 'model_id', 'governorate_id', 'area_id', 'color_id', 'body_type_id', 'fuel_type_id', 'transmission_id', 'condition_id', 'year', 'price', 'mileage', 'title', 'description', 'plate_number', 'vin'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $listing->setAttribute($field, $attributes[$field]);
            }
        }

        if ($status === ListingStatus::Published) {
            $listing->published_at = now();
            $listing->first_published_at = now();
            $listing->expires_at = now()->addDays(30);
        }

        if ($status === ListingStatus::Pending) {
            $listing->submitted_at = now();
        }

        app(SearchTextBuilder::class)->apply($listing);

        $listing->save();

        return $listing->fresh();
    }

    /**
     * @return Collection<int, ListingImage>
     */
    protected function makeReadyImages(Listing $listing, int $count = 5): Collection
    {
        $images = collect();

        for ($i = 0; $i < $count; $i++) {
            $publicId = (string) Str::ulid();
            $images->push(ListingImage::query()->create([
                'listing_id' => $listing->id,
                'disk' => 'public',
                'variants' => [
                    'thumb' => "listings/{$listing->public_id}/{$publicId}/thumb.webp",
                    'medium' => "listings/{$listing->public_id}/{$publicId}/medium.webp",
                    'large' => "listings/{$listing->public_id}/{$publicId}/large.webp",
                ],
                'mime' => 'image/webp',
                'size_bytes' => 1024,
                'width' => 800,
                'height' => 600,
                'sort_order' => $i,
                'is_primary' => $i === 0,
                'processing_status' => ImageProcessingStatus::Ready,
                'processed_at' => now(),
            ]));
        }

        return $images;
    }

    protected function tokenFor(User $user): string
    {
        return app(TokenService::class)->issue($user)['token'];
    }

    /**
     * @return array<string, string>
     */
    protected function authHeaders(User $user): array
    {
        return [
            'Authorization' => 'Bearer '.$this->tokenFor($user),
            'Accept' => 'application/json',
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function insertOtp(string $rawPhone, string $code = '123456', OtpPurpose $purpose = OtpPurpose::Login, array $overrides = []): OtpCode
    {
        $phone = PhoneNormalizer::normalize($rawPhone) ?? $rawPhone;

        return OtpCode::query()->create(array_merge([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => hash_hmac('sha256', $code, (string) config('app.key')),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5),
            'ip_hash' => null,
        ], $overrides));
    }
}
