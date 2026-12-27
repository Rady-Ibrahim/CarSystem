<?php

namespace App\Domain\Listings\Actions;

use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Exceptions\InvalidStatusTransitionException;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Services\ListingSubmissionValidator;
use App\Domain\Listings\Services\ListingWorkflow;
use App\Domain\Search\SearchTextBuilder;
use App\Domain\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;

class SubmitListingAction
{
    public function __construct(
        private readonly ListingSubmissionValidator $validator,
        private readonly ListingWorkflow $workflow,
        private readonly SearchTextBuilder $searchText,
    ) {
    }

    public function execute(Listing $listing, User $user): Listing
    {
        return DB::transaction(function () use ($listing, $user): Listing {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [ListingStatus::Draft, ListingStatus::Rejected, ListingStatus::Expired], true)) {
                throw new InvalidStatusTransitionException();
            }

            $this->searchText->apply($locked);
            $locked->save();
            $locked->load('images');

            $errors = $this->validator->errors($locked);

            if ($errors !== []) {
                throw DomainException::validation($errors);
            }

            $from = $locked->status;
            $reason = $from === ListingStatus::Expired ? 'renewed' : 'submitted';

            return $this->workflow->transition(
                $locked->id,
                ListingStatus::Pending,
                ActorType::User,
                $user->id,
                $reason,
                metadata: ['images_count' => $locked->images->count()],
            );
        });
    }
}
