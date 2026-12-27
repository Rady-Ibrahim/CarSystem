<?php

namespace App\Domain\Listings\Actions;

use App\Domain\Auth\Models\User;
use App\Domain\Listings\Enums\ActorType;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Enums\ListingType;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Models\ListingStatusHistory;
use App\Domain\Search\SearchTextBuilder;
use App\Domain\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;

class CreateDraftAction
{
    public function __construct(private readonly SearchTextBuilder $searchText)
    {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, array $data): Listing
    {
        return DB::transaction(function () use ($user, $data): Listing {
            $maxActive = (int) config('listings.limits.listings_max_active', 10);
            $maxDrafts = (int) config('listings.limits.listings_max_drafts', 50);

            $activeCount = Listing::query()
                ->where('user_id', $user->id)
                ->whereIn('status', [ListingStatus::Pending->value, ListingStatus::Published->value, ListingStatus::Suspended->value])
                ->count();

            if ($activeCount >= $maxActive) {
                throw DomainException::validation(['status' => ['تم الوصول إلى الحد الأقصى لعدد الإعلانات النشطة.']]);
            }

            $draftCount = Listing::query()
                ->where('user_id', $user->id)
                ->where('status', ListingStatus::Draft->value)
                ->count();

            if ($draftCount >= $maxDrafts) {
                throw DomainException::validation(['status' => ['تم الوصول إلى الحد الأقصى لعدد المسودات.']]);
            }

            $listing = new Listing($this->contentAttributes($data));
            $listing->user_id = $user->id;
            $listing->type = ListingType::Car;
            $listing->status = ListingStatus::Draft;
            $listing->content_version = 1;
            $listing->save();

            $this->searchText->apply($listing);
            $listing->save();

            ListingStatusHistory::query()->create([
                'listing_id' => $listing->id,
                'from_status' => null,
                'to_status' => ListingStatus::Draft,
                'actor_type' => ActorType::User,
                'actor_id' => $user->id,
                'reason_code' => 'draft_created',
                'metadata' => ['content_version' => $listing->content_version],
            ]);

            return $listing->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function contentAttributes(array $data): array
    {
        $allowed = [
            'brand_id', 'model_id', 'governorate_id', 'area_id',
            'color_id', 'body_type_id', 'fuel_type_id', 'transmission_id', 'condition_id',
            'year', 'price', 'mileage', 'title', 'description', 'plate_number', 'vin',
        ];

        $attributes = array_intersect_key($data, array_flip($allowed));

        if (isset($attributes['vin']) && is_string($attributes['vin'])) {
            $attributes['vin'] = strtoupper(trim($attributes['vin']));
        }

        if (isset($attributes['plate_number']) && is_string($attributes['plate_number'])) {
            $attributes['plate_number'] = trim($attributes['plate_number']);
        }

        return $attributes;
    }
}
