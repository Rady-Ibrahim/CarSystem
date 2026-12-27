<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Auth\Models\User;
use App\Domain\Notifications\Jobs\SendPushJob;
use App\Domain\Notifications\Jobs\SendSmsJob;
use App\Domain\Notifications\Notifications\ListingStatusChangedNotification;
use Illuminate\Support\Str;

class NotificationService
{
    public function listingStatusChanged(
        User $owner,
        string $title,
        string $body,
        ?string $listingPublicId = null,
        ?string $status = null,
        ?string $reasonCode = null,
        bool $sms = false,
        ?string $smsMessage = null,
    ): ?string {
        if (! $owner->isActive()) {
            return null;
        }

        $notification = new ListingStatusChangedNotification(
            $title,
            $body,
            $listingPublicId,
            $status,
            $reasonCode,
        );
        $notification->id = (string) Str::uuid();

        try {
            $owner->notify($notification);
        } catch (\Throwable) {
            return null;
        }

        try {
            SendPushJob::dispatch(
                $notification->id,
                (int) $owner->id,
                $title,
                $body,
                array_filter([
                    'listing_id' => $listingPublicId,
                    'status' => $status,
                    'reason_code' => $reasonCode,
                    'category' => 'listing',
                ], static fn ($value) => $value !== null),
            );
        } catch (\Throwable) {
        }

        if ($sms && is_string($owner->phone) && $owner->phone !== '') {
            try {
                SendSmsJob::dispatch(
                    $notification->id,
                    (int) $owner->id,
                    $smsMessage ?? ($title.': '.$body),
                );
            } catch (\Throwable) {
            }
        }

        return $notification->id;
    }
}
