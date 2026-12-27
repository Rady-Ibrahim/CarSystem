<?php

namespace App\Console\Commands;

use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use App\Domain\Notifications\Services\NotificationService;
use Illuminate\Console\Command;

class SendExpiryRemindersCommand extends Command
{
    protected $signature = 'listings:send-expiry-reminders';

    protected $description = 'Notify owners about published listings expiring soon';

    public function handle(NotificationService $notifications): int
    {
        $days = max(1, (int) config('listings.limits.listing_expiring_soon_days', 3));
        $now = now();
        $sent = 0;

        Listing::query()
            ->where('status', ListingStatus::Published->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', $now)
            ->where('expires_at', '<=', $now->copy()->addDays($days))
            ->whereNull('expiry_reminder_sent_at')
            ->with('user')
            ->select('id', 'user_id', 'public_id', 'expires_at', 'expiry_reminder_sent_at')
            ->chunkById(500, function ($listings) use ($notifications, &$sent): void {
                foreach ($listings as $listing) {
                    $claimed = Listing::query()
                        ->whereKey($listing->id)
                        ->whereNull('expiry_reminder_sent_at')
                        ->update(['expiry_reminder_sent_at' => now()]);

                    if ($claimed === 0) {
                        continue;
                    }

                    $sent++;

                    $owner = $listing->user;

                    if ($owner instanceof User) {
                        $date = $listing->expires_at?->format('Y-m-d') ?? '';

                        $notifications->listingStatusChanged(
                            $owner,
                            'إعلانك ينتهي قريباً',
                            "ينتهي إعلانك بتاريخ {$date}. جدّده للاستمرار في الظهور.",
                            $listing->public_id,
                            ListingStatus::Published->value,
                            'listing_expiring_soon',
                        );
                    }
                }
            });

        $this->info("Expiry reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
