<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Analytics\Services\AnalyticsRecorder;
use App\Domain\Auth\Models\User;
use App\Domain\Listings\Actions\CreateDraftAction;
use App\Domain\Listings\Actions\DeleteListingAction;
use App\Domain\Listings\Actions\MarkListingSoldAction;
use App\Domain\Listings\Actions\RenewListingAction;
use App\Domain\Listings\Actions\SubmitListingAction;
use App\Domain\Listings\Actions\UpdateListingAction;
use App\Domain\Listings\Actions\WithdrawListingAction;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Models\Listing;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListingRequest;
use App\Http\Resources\Api\V1\MyListingResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class MyListingController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const RELATIONS = [
        'brand', 'model', 'governorate', 'area', 'color', 'bodyType',
        'fuelType', 'transmission', 'condition', 'primaryImage',
    ];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'nullable', 'string', Rule::in(ListingStatus::values())],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $user = $request->user();
        $query = Listing::withTrashed()->where('user_id', $user->id);

        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        } else {
            $query->where('status', '!=', ListingStatus::Deleted->value);
        }

        $paginator = $query
            ->with(self::RELATIONS)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 20))
            ->withQueryString();

        $paginator->getCollection()->transform(function (Listing $listing): Listing {
            $listing->setAttribute('is_favourited', false);

            return $listing;
        });

        return ApiResponse::paginated($paginator, MyListingResource::class);
    }

    public function store(ListingRequest $request, CreateDraftAction $action, AnalyticsRecorder $analytics): JsonResponse
    {
        $user = $request->user();
        $listing = $action->execute($user, $request->validated());
        $analytics->record('listing_draft_created', $user->id, $listing->id);

        return ApiResponse::message(
            MyListingResource::make($this->present($listing))->resolve(),
            __('api.messages.listing_created'),
            201,
        );
    }

    public function show(Request $request, string $listing): JsonResponse
    {
        $model = $this->resolveOwned($request, $listing);

        return ApiResponse::success(MyListingResource::make($this->present($model))->resolve());
    }

    public function update(ListingRequest $request, string $listing, UpdateListingAction $action): JsonResponse
    {
        $model = $this->resolveOwned($request, $listing);
        $updated = $action->execute($model, $request->user(), $request->validated());

        return ApiResponse::message(
            MyListingResource::make($this->present($updated))->resolve(),
            __('api.messages.listing_updated'),
        );
    }

    public function destroy(Request $request, string $listing, DeleteListingAction $action): Response
    {
        $model = $this->resolveOwned($request, $listing);
        $action->execute($model, $request->user());

        return response()->noContent();
    }

    public function submit(Request $request, string $listing, SubmitListingAction $action, AnalyticsRecorder $analytics): JsonResponse
    {
        $model = $this->resolveOwned($request, $listing);
        $updated = $action->execute($model, $request->user());
        $analytics->record('listing_submitted', $request->user()->id, $updated->id, [
            'images_count' => $updated->images()->count(),
        ]);

        return ApiResponse::message(
            MyListingResource::make($this->present($updated))->resolve(),
            __('api.messages.listing_submitted'),
        );
    }

    public function withdraw(Request $request, string $listing, WithdrawListingAction $action): JsonResponse
    {
        $model = $this->resolveOwned($request, $listing);
        $updated = $action->execute($model, $request->user());

        return ApiResponse::message(
            MyListingResource::make($this->present($updated))->resolve(),
            __('api.messages.listing_withdrawn'),
        );
    }

    public function sold(Request $request, string $listing, MarkListingSoldAction $action, AnalyticsRecorder $analytics): JsonResponse
    {
        $model = $this->resolveOwned($request, $listing);
        $updated = $action->execute($model, $request->user());
        $analytics->record('listing_sold', $request->user()->id, $updated->id);

        return ApiResponse::message(
            MyListingResource::make($this->present($updated))->resolve(),
            __('api.messages.listing_sold'),
        );
    }

    public function renew(Request $request, string $listing, RenewListingAction $action, AnalyticsRecorder $analytics): JsonResponse
    {
        $model = $this->resolveOwned($request, $listing);
        $updated = $action->execute($model, $request->user());
        $analytics->record('listing_renewed', $request->user()->id, $updated->id);

        return ApiResponse::message(
            MyListingResource::make($this->present($updated))->resolve(),
            __('api.messages.listing_renewed'),
        );
    }

    private function resolveOwned(Request $request, string $publicId): Listing
    {
        $listing = Listing::withTrashed()->where('public_id', $publicId)->first();

        if ($listing === null) {
            throw new DomainException(ErrorCode::LISTING_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! $listing->isOwnedBy($user)) {
            throw new DomainException(ErrorCode::LISTING_NOT_OWNED);
        }

        return $listing;
    }

    private function present(Listing $listing): Listing
    {
        $fresh = Listing::withTrashed()->whereKey($listing->id)->firstOrFail();
        $fresh->load(array_merge(self::RELATIONS, ['images', 'statusHistory']));
        $fresh->setAttribute('is_favourited', false);

        return $fresh;
    }
}
