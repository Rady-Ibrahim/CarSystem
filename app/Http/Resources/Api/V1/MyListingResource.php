<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Models\ListingStatusHistory;
use App\Domain\Shared\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * @mixin Listing
 */
class MyListingResource extends ListingCardResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $base = parent::toArray($request);

        $extra = [
            'status' => $this->status?->value,
            'description' => $this->description,
            'content_version' => (int) $this->content_version,
            'rejection_reason_code' => $this->rejection_reason_code,
            'rejection_reason_label' => $this->rejection_reason_code
                ? (config('listings.rejection_reasons.'.$this->rejection_reason_code) ?? $this->rejection_reason_code)
                : null,
            'moderation_note' => $this->moderation_note,
            'submitted_at' => ApiResponse::isoDate($this->submitted_at),
            'reviewed_at' => ApiResponse::isoDate($this->reviewed_at),
            'expires_at' => ApiResponse::isoDate($this->expires_at),
            'sold_at' => ApiResponse::isoDate($this->sold_at),
            'plate_masked' => $this->mask($this->plate_number),
            'vin_masked' => $this->mask($this->vin),
            'specs' => [
                'color' => self::spec($this->color),
                'body_type' => self::spec($this->bodyType),
                'fuel_type' => self::spec($this->fuelType),
                'transmission' => self::spec($this->transmission),
                'condition' => self::spec($this->condition),
            ],
        ];

        if ($this->relationLoaded('images')) {
            $extra['images'] = OwnerImageResource::collection($this->images)->resolve();
        }

        if ($this->relationLoaded('statusHistory')) {
            $extra['status_history'] = $this->statusHistory->map(fn (ListingStatusHistory $history) => [
                'from_status' => $history->from_status?->value,
                'to_status' => $history->to_status?->value,
                'actor_type' => $history->actor_type?->value,
                'reason_code' => $history->reason_code,
                'note' => $history->note,
                'created_at' => ApiResponse::isoDate($history->created_at),
            ])->all();
        }

        return array_merge($base, $extra);
    }

    private function mask(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $tail = mb_substr($value, -4);

        return '•••• '.$tail;
    }
}
