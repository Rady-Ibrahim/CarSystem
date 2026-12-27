<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Media\Models\ListingImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ListingImage
 */
class OwnerImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'processing_status' => $this->processing_status?->value,
            'failure_code' => $this->failure_code,
            'urls' => $this->variantUrls(),
            'width' => $this->width,
            'height' => $this->height,
            'size_bytes' => $this->size_bytes,
            'mime' => $this->mime,
            'sort_order' => (int) $this->sort_order,
            'is_primary' => (bool) $this->is_primary,
        ];
    }
}
