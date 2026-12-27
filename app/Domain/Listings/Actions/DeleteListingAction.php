<?php

namespace App\Domain\Listings\Actions;

use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Exceptions\InvalidStatusTransitionException;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Services\ListingWorkflow;
use Illuminate\Support\Facades\DB;

class DeleteListingAction
{
    public function __construct(private readonly ListingWorkflow $workflow)
    {
    }

    public function execute(Listing $listing, User $user): void
    {
        DB::transaction(function () use ($listing, $user): void {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === ListingStatus::Deleted) {
                throw new InvalidStatusTransitionException();
            }

            $this->workflow->transition(
                $locked->id,
                ListingStatus::Deleted,
                ActorType::User,
                $user->id,
                'owner_deleted',
            );
        });
    }
}
