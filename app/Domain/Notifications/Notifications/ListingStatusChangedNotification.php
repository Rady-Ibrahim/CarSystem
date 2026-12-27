<?php

namespace App\Domain\Notifications\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ListingStatusChangedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $listingPublicId = null,
        public readonly ?string $status = null,
        public readonly ?string $reasonCode = null,
        public readonly string $category = 'listing',
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => $this->category,
            'title' => $this->title,
            'body' => $this->body,
            'listing_id' => $this->listingPublicId,
            'status' => $this->status,
            'reason_code' => $this->reasonCode,
        ];
    }
}
