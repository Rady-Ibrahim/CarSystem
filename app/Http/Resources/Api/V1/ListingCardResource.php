<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Listings\Models\Listing;
use App\Domain\Shared\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Listing
 */
class ListingCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $primary = $this->relationLoaded('primaryImage') ? $this->primaryImage : null;

        return [
            'id' => $this->public_id,
            'title' => $this->title,
            'price' => $this->numericPrice(),
            'currency' => 'EGP',
            'year' => $this->year,
            'mileage' => $this->mileage,
            'brand' => self::brief($this->brand),
            'model' => self::brief($this->model),
            'governorate' => self::brief($this->governorate),
            'area' => self::brief($this->area),
            'primary_image' => $primary === null ? null : [
                'thumb' => $primary->urlFor('thumb'),
                'medium' => $primary->urlFor('medium'),
            ],
            'is_favourited' => (bool) ($this->is_favourited ?? false),
            'published_at' => ApiResponse::isoDate($this->published_at),
        ];
    }

    protected function numericPrice(): int|float|null
    {
        if ($this->price === null) {
            return null;
        }

        $value = (float) $this->price;

        return $value === floor($value) ? (int) $value : $value;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function brief(mixed $model): ?array
    {
        if ($model === null) {
            return null;
        }

        return [
            'id' => $model->id,
            'name_ar' => $model->name_ar,
            'name_en' => $model->name_en ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function spec(mixed $model): ?array
    {
        if ($model === null) {
            return null;
        }

        $data = [
            'id' => $model->id,
            'name_ar' => $model->name_ar,
            'name_en' => $model->name_en ?? null,
            'slug' => $model->slug ?? null,
        ];

        if (isset($model->hex_code)) {
            $data['hex_code'] = $model->hex_code;
        }

        return $data;
    }
}
