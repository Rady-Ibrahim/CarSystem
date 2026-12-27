<?php

namespace App\Domain\Listings\Actions;

use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Exceptions\InvalidStatusTransitionException;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Services\ListingWorkflow;
use Illuminate\Support\Facades\DB;

class MarkListingSoldAction
{
    public function __construct(private readonly ListingWorkflow $workflow)
    {
    }

    public function execute(Listing $listing, User $user): Listing
    {
        return DB::transaction(function () use ($listing, $user): Listing {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ListingStatus::Published) {
                throw new InvalidStatusTransitionException();
            }

            return $this->workflow->transition(
                $locked->id,
                ListingStatus::Sold,
                ActorType::User,
                $user->id,
                'sold_by_owner',
            );
        });
    }
}
