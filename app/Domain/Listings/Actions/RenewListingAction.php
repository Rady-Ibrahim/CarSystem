<?php

namespace App\Domain\Listings\Actions;

use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Exceptions\InvalidStatusTransitionException;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Services\ListingSubmissionValidator;
use App\Domain\Listings\Services\ListingWorkflow;
use App\Domain\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;

class RenewListingAction
{
    public function __construct(
        private readonly ListingSubmissionValidator $validator,
        private readonly ListingWorkflow $workflow,
    ) {
    }

    public function execute(Listing $listing, User $user): Listing
    {
        return DB::transaction(function () use ($listing, $user): Listing {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ListingStatus::Expired) {
                throw new InvalidStatusTransitionException();
            }

            $errors = $this->validator->errors($locked);

            if ($errors !== []) {
                throw DomainException::validation($errors);
            }

            return $this->workflow->transition(
                $locked->id,
                ListingStatus::Pending,
                ActorType::User,
                $user->id,
                'renewed',
            );
        });
    }
}
