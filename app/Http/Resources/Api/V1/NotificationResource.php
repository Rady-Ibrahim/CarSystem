<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Shared\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * @mixin DatabaseNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = is_array($this->data) ? $this->data : [];

        return [
            'id' => $this->id,
            'type' => $this->type,
            'category' => $data['category'] ?? 'general',
            'title' => $data['title'] ?? '',
            'body' => $data['body'] ?? '',
            'listing_id' => $data['listing_id'] ?? null,
            'status' => $data['status'] ?? null,
            'reason_code' => $data['reason_code'] ?? null,
            'read_at' => ApiResponse::isoDate($this->read_at),
            'created_at' => ApiResponse::isoDate($this->created_at),
        ];
    }
}
