<?php

namespace App\Console\Commands;

use App\Domain\Analytics\Services\AnalyticsRecorder;
use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Services\ListingWorkflow;
use App\Domain\Notifications\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireListingsCommand extends Command
{
    protected $signature = 'listings:expire';

    protected $description = 'Expire published listings whose expiry time has passed';

    public function handle(ListingWorkflow $workflow, AnalyticsRecorder $analytics, NotificationService $notifications): int
    {
        $expired = 0;

        Listing::query()
            ->where('status', ListingStatus::Published->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->select('id')
            ->chunkById(500, function ($rows) use ($workflow, $analytics, $notifications, &$expired): void {
                foreach ($rows as $row) {
                    $expiredListing = null;

                    $didExpire = DB::transaction(function () use ($row, $workflow, $analytics, &$expiredListing): bool {
                        $listing = Listing::query()->whereKey($row->id)->lockForUpdate()->first();

                        if ($listing === null
                            || $listing->status !== ListingStatus::Published
                            || $listing->expires_at === null
                            || $listing->expires_at->isFuture()) {
                            return false;
                        }

                        $expiredListing = $workflow->transition(
                            $listing->id,
                            ListingStatus::Expired,
                            ActorType::System,
                            null,
                            'listing_expired',
                        );

                        $analytics->record('listing_expired', null, $listing->id);

                        return true;
                    });

                    if (! $didExpire || ! $expiredListing instanceof Listing) {
                        continue;
                    }

                    $expired++;

                    $owner = User::query()->find($expiredListing->user_id);

                    if ($owner !== null) {
                        $notifications->listingStatusChanged(
                            $owner,
                            'انتهت صلاحية إعلانك',
                            'انتهت صلاحية إعلانك، ويمكنك تجديده من صفحة إعلاناتي لإعادة مراجعته.',
                            $expiredListing->public_id,
                            ListingStatus::Expired->value,
                            'listing_expired',
                        );
                    }
                }
            });

        $this->info("Expired listings: {$expired}");

        return self::SUCCESS;
    }
}
