<?php

namespace App\Domain\Listings\Services;

use App\Domain\Admin\Services\SettingsService;
use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Events\ListingTransitioned;
use App\Domain\Listings\Exceptions\InvalidStatusTransitionException;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Models\ListingStatusHistory;
use App\Domain\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;

class ListingWorkflow
{
    public function __construct(private readonly SettingsService $settings)
    {
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function transition(
        int $listingId,
        ListingStatus $to,
        ActorType $actorType,
        ?int $actorId = null,
        ?string $reasonCode = null,
        ?string $note = null,
        array $metadata = [],
    ): Listing {
        return DB::transaction(function () use ($listingId, $to, $actorType, $actorId, $reasonCode, $note, $metadata): Listing {
            $listing = Listing::withTrashed()->whereKey($listingId)->lockForUpdate()->firstOrFail();
            $from = $listing->status;

            if (! $from->canTransitionTo($to)) {
                throw new InvalidStatusTransitionException();
            }

            if ($to === ListingStatus::Rejected && ($reasonCode === null || trim($reasonCode) === '')) {
                throw DomainException::validation(['rejection_reason_code' => ['سبب الرفض مطلوب.']]);
            }

            $now = now();
            $listing->status = $to;

            switch ($to) {
                case ListingStatus::Published:
                    $listing->rejection_reason_code = null;
                    $listing->moderation_note = $note;
                    $listing->reviewed_at = $now;
                    $listing->reviewed_by_admin_id = $actorType === ActorType::Admin ? $actorId : null;
                    $listing->published_at ??= $now;
                    $listing->first_published_at ??= $now;

                    if ($listing->expires_at === null || $listing->expires_at->isPast()) {
                        $ttlDays = max(1, $this->settings->int('listing_ttl_days', (int) config('listings.limits.listing_ttl_days', 30)));
                        $listing->expires_at = $now->copy()->addDays($ttlDays);
                    }

                    $listing->auto_suspended_at = null;
                    break;

                case ListingStatus::Rejected:
                    $listing->rejection_reason_code = $reasonCode;
                    $listing->moderation_note = $note;
                    $listing->reviewed_at = $now;
                    $listing->reviewed_by_admin_id = $actorType === ActorType::Admin ? $actorId : null;
                    break;

                case ListingStatus::Pending:
                    $listing->submitted_at = $now;
                    $listing->reviewed_at = null;
                    $listing->reviewed_by_admin_id = null;
                    $listing->rejection_reason_code = null;
                    $listing->moderation_note = null;
                    break;

                case ListingStatus::Draft:
                    $listing->reviewed_at = null;
                    $listing->reviewed_by_admin_id = null;
                    break;

                case ListingStatus::Suspended:
                    $listing->moderation_note = $note;
                    $listing->reviewed_at = $now;
                    $listing->reviewed_by_admin_id = $actorType === ActorType::Admin ? $actorId : null;

                    if ($actorType === ActorType::System) {
                        $listing->auto_suspended_at = $now;
                    }
                    break;

                case ListingStatus::Sold:
                    $listing->sold_at = $now;
                    break;

                case ListingStatus::Deleted:
                    $listing->deleted_at = $now;
                    break;

                case ListingStatus::Expired:
                    break;
            }

            $listing->save();

            ListingStatusHistory::query()->create([
                'listing_id' => $listing->id,
                'from_status' => $from,
                'to_status' => $to,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'reason_code' => $reasonCode,
                'note' => $note,
                'metadata' => array_merge($metadata, [
                    'content_version' => $listing->content_version,
                ]),
            ]);

            DB::afterCommit(function () use ($listing, $from, $to, $actorType, $actorId, $reasonCode, $metadata): void {
                event(new ListingTransitioned($listing, $from, $to, $actorType, $actorId, $reasonCode, $metadata));
            });

            return $listing->fresh();
        });
    }

    public function reopenPublishedForReview(int $listingId, ?int $ownerId, string $reason = 'edit_requires_review'): Listing
    {
        return DB::transaction(function () use ($listingId, $ownerId, $reason): Listing {
            $listing = Listing::query()->whereKey($listingId)->lockForUpdate()->firstOrFail();

            if ($listing->status !== ListingStatus::Published) {
                return $listing;
            }

            $listing->content_version = (int) $listing->content_version + 1;
            $listing->save();

            return $this->transition(
                $listing->id,
                ListingStatus::Pending,
                ActorType::User,
                $ownerId,
                $reason,
            );
        });
    }
}
