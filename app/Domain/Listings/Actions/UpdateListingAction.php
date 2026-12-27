<?php

namespace App\Domain\Listings\Actions;

use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Exceptions\InvalidStatusTransitionException;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Services\ListingWorkflow;
use App\Domain\Search\SearchTextBuilder;
use Illuminate\Support\Facades\DB;

class UpdateListingAction
{
    public function __construct(
        private readonly SearchTextBuilder $searchText,
        private readonly ListingWorkflow $workflow,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Listing $listing, User $user, array $data): Listing
    {
        return DB::transaction(function () use ($listing, $user, $data): Listing {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isEditableByOwner()) {
                throw new InvalidStatusTransitionException();
            }

            $allowed = array_merge(
                (array) config('listings.reviewable_fields', []),
                ['plate_number', 'vin'],
            );

            $attributes = array_intersect_key($data, array_flip($allowed));

            if (array_key_exists('vin', $attributes) && is_string($attributes['vin'])) {
                $attributes['vin'] = strtoupper(trim($attributes['vin']));
            }

            if (array_key_exists('plate_number', $attributes) && is_string($attributes['plate_number'])) {
                $attributes['plate_number'] = trim($attributes['plate_number']);
            }

            $locked->fill($attributes);
            $this->searchText->apply($locked);

            if (! $locked->isDirty()) {
                return $locked;
            }

            $dirtyKeys = array_keys($locked->getDirty());
            $reviewable = (array) config('listings.reviewable_fields', []);
            $reviewableChanged = array_intersect($dirtyKeys, $reviewable) !== [];

            $wasPublished = $locked->status === ListingStatus::Published;

            if ($reviewableChanged && ! $wasPublished) {
                $locked->content_version = (int) $locked->content_version + 1;
            }

            $locked->save();

            if ($wasPublished && $reviewableChanged) {
                return $this->workflow->reopenPublishedForReview($locked->id, $user->id, 'edit_requires_review');
            }

            return $locked->fresh();
        });
    }
}
