<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Listings\Models\Listing;
use App\Domain\Media\Enums\ImageProcessingStatus;
use App\Domain\Shared\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * @mixin Listing
 */
class ListingDetailResource extends ListingCardResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $base = parent::toArray($request);

        $images = $this->relationLoaded('images')
            ? $this->images->where('processing_status', ImageProcessingStatus::Ready)->values()
            : collect();

        $seller = $this->relationLoaded('user') ? $this->user : null;

        return array_merge($base, [
            'description' => $this->description,
            'images' => $images->map(fn ($image) => [
                'id' => $image->public_id,
                'urls' => $image->variantUrls(),
                'width' => $image->width,
                'height' => $image->height,
                'is_primary' => (bool) $image->is_primary,
            ])->all(),
            'specs' => [
                'color' => self::spec($this->color),
                'body_type' => self::spec($this->bodyType),
                'fuel_type' => self::spec($this->fuelType),
                'transmission' => self::spec($this->transmission),
                'condition' => self::spec($this->condition),
            ],
            'seller' => $seller === null ? null : [
                'display_name' => $seller->name ?: 'بائع',
                'member_since' => ApiResponse::isoDate($seller->created_at),
            ],
            'views_count' => (int) $this->views_count,
            'favourites_count' => (int) $this->favourites_count,
        ]);
    }
}
