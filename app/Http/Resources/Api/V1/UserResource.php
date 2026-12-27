<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Auth\Models\User;
use App\Domain\Shared\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'phone' => $this->phone,
            'status' => $this->status?->value,
            'push_enabled' => (bool) $this->push_enabled,
            'phone_verified_at' => ApiResponse::isoDate($this->phone_verified_at),
            'created_at' => ApiResponse::isoDate($this->created_at),
            'listings_count' => (int) ($this->listings_count ?? 0),
            'favourites_count' => (int) ($this->favourites_count ?? 0),
        ];
    }
}
