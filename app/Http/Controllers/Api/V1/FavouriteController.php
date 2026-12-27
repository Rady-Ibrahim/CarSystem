<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Analytics\Services\AnalyticsRecorder;
use App\Domain\Engagement\Models\Favourite;
use App\Domain\Listings\Models\Listing;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ListingCardResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FavouriteController extends Controller
{
    public function store(Request $request, string $listing, AnalyticsRecorder $analytics): JsonResponse
    {
        $user = $request->user();

        $model = Listing::query()->published()->where('public_id', $listing)->first();

        if ($model === null) {
            throw new DomainException(ErrorCode::LISTING_NOT_FOUND);
        }

        $favourite = Favourite::query()->firstOrCreate([
            'user_id' => $user->id,
            'listing_id' => $model->id,
        ]);

        if ($favourite->wasRecentlyCreated) {
            Listing::query()->whereKey($model->id)->increment('favourites_count');
            $analytics->record('listing_favourited', $user->id, $model->id);
        }

        return ApiResponse::success(
            ['is_favourited' => true],
            $favourite->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function destroy(Request $request, string $listing, AnalyticsRecorder $analytics): Response
    {
        $user = $request->user();

        $model = Listing::withTrashed()->where('public_id', $listing)->first();

        if ($model === null) {
            throw new DomainException(ErrorCode::LISTING_NOT_FOUND);
        }

        $deleted = Favourite::query()
            ->where('user_id', $user->id)
            ->where('listing_id', $model->id)
            ->delete();

        if ($deleted > 0) {
            Listing::query()->whereKey($model->id)->where('favourites_count', '>', 0)->decrement('favourites_count');
            $analytics->record('listing_unfavourited', $user->id, $model->id);
        }

        return response()->noContent();
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = min(50, max(1, (int) $request->query('per_page', 20)));

        $paginator = Listing::query()
            ->join('favourites', 'favourites.listing_id', '=', 'listings.id')
            ->where('favourites.user_id', $user->id)
            ->select('listings.*')
            ->with(['brand', 'model', 'governorate', 'area', 'primaryImage'])
            ->orderByDesc('favourites.created_at')
            ->orderByDesc('listings.id')
            ->paginate($perPage)
            ->withQueryString();

        $paginator->getCollection()->transform(function (Listing $listing): Listing {
            $listing->setAttribute('is_favourited', true);

            return $listing;
        });

        return ApiResponse::paginated($paginator, ListingCardResource::class);
    }
}
