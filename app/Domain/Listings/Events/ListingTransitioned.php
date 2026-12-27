<?php

namespace App\Domain\Listings\Events;

use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use Illuminate\Foundation\Events\Dispatchable;

class ListingTransitioned
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly Listing $listing,
        public readonly ?ListingStatus $from,
        public readonly ListingStatus $to,
        public readonly ActorType $actorType,
        public readonly ?int $actorId = null,
        public readonly ?string $reasonCode = null,
        public readonly array $metadata = [],
    ) {
    }
}
