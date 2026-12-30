<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Analytics\Services\AnalyticsRecorder;
use App\Domain\Engagement\Models\Favourite;
use App\Domain\Listings\Models\Listing;
use App\Domain\Search\SearchTextNormalizer;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ListingCardResource;
use App\Http\Resources\Api\V1\ListingDetailResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ListingController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const FILTER_KEYS = [
        'q', 'governorate_id', 'area_id', 'brand_id', 'model_id',
        'year_from', 'year_to', 'price_from', 'price_to', 'mileage_max',
        'color_id', 'body_type_id', 'fuel_type_id', 'transmission_id', 'condition_id',
    ];

    /**
     * @var array<int, string>
     */
    private const SORTS = ['newest', 'price_asc', 'price_desc', 'year_desc', 'mileage_asc', 'relevance'];

    public function index(Request $request, AnalyticsRecorder $analytics): JsonResponse
    {
        $query = $request->query();
        $allowed = array_merge(self::FILTER_KEYS, ['sort', 'page', 'per_page']);
        $unknown = array_diff(array_keys($query), $allowed);

        if ($unknown !== []) {
            throw new DomainException(ErrorCode::UNKNOWN_FILTER, [
                'filter' => ['عامل تصفية غير معروف: '.implode(', ', $unknown)],
            ]);
        }

        $validator = Validator::make($query, [
            'q' => ['nullable', 'string', 'max:100'],
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'area_id' => ['nullable', 'integer', 'min:1'],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'model_id' => ['nullable', 'integer', 'min:1'],
            'year_from' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'year_to' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'price_from' => ['nullable', 'numeric', 'min:0'],
            'price_to' => ['nullable', 'numeric', 'min:0'],
            'mileage_max' => ['nullable', 'integer', 'min:0'],
            'color_id' => ['nullable', 'integer', 'min:1'],
            'body_type_id' => ['nullable', 'integer', 'min:1'],
            'fuel_type_id' => ['nullable', 'integer', 'min:1'],
            'transmission_id' => ['nullable', 'integer', 'min:1'],
            'condition_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', 'in:'.implode(',', self::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $data = $validator->validated();
        $sort = (string) ($data['sort'] ?? 'newest');
        $perPage = (int) ($data['per_page'] ?? 20);

        $baseQuery = Listing::query()->published()->with([
            'brand', 'model', 'governorate', 'area', 'primaryImage',
        ]);

        $q = trim((string) ($data['q'] ?? ''));

        if ($q !== '') {
            $normalized = SearchTextNormalizer::normalize($q);

            if (mb_strlen($normalized) < 2) {
                throw new DomainException(ErrorCode::SEARCH_QUERY_TOO_SHORT);
            }

            $boolean = SearchTextNormalizer::booleanQuery($normalized);

            if ($boolean === '') {
                throw new DomainException(ErrorCode::SEARCH_QUERY_TOO_SHORT);
            }

            $baseQuery->whereRaw('MATCH(search_text) AGAINST (? IN BOOLEAN MODE)', [$boolean]);
        }

        $filters = [
            'governorate_id', 'area_id', 'brand_id', 'model_id',
            'color_id', 'body_type_id', 'fuel_type_id', 'transmission_id', 'condition_id',
        ];

        $filtersCount = $q !== '' ? 1 : 0;

        foreach ($filters as $field) {
            if (isset($data[$field]) && $data[$field] !== null) {
                $baseQuery->where($field, (int) $data[$field]);
                $filtersCount++;
            }
        }

        if (isset($data['year_from'])) {
            $baseQuery->where('year', '>=', (int) $data['year_from']);
            $filtersCount++;
        }
        if (isset($data['year_to'])) {
            $baseQuery->where('year', '<=', (int) $data['year_to']);
            $filtersCount++;
        }
        if (isset($data['price_from'])) {
            $baseQuery->where('price', '>=', (float) $data['price_from']);
            $filtersCount++;
        }
        if (isset($data['price_to'])) {
            $baseQuery->where('price', '<=', (float) $data['price_to']);
            $filtersCount++;
        }
        if (isset($data['mileage_max'])) {
            $baseQuery->where('mileage', '<=', (int) $data['mileage_max']);
            $filtersCount++;
        }

        $this->applySort($baseQuery, $sort, $q !== '' ? SearchTextNormalizer::normalize($q) : '');

        $paginator = $baseQuery->paginate($perPage)->withQueryString();

        $user = $request->user('sanctum');
        $favouriteIds = collect();

        if ($user !== null && $paginator->isNotEmpty()) {
            $favouriteIds = Favourite::query()
                ->where('user_id', $user->id)
                ->whereIn('listing_id', $paginator->getCollection()->pluck('id'))
                ->pluck('listing_id')
                ->flip();
        }

        $paginator->getCollection()->transform(function (Listing $listing) use ($favouriteIds): Listing {
            $listing->setAttribute('is_favourited', $favouriteIds->has($listing->id));

            return $listing;
        });

        if ($filtersCount > 0) {
            $analytics->record('search_performed', $user?->id, null, [
                'q_normalized' => $q !== '' ? SearchTextNormalizer::normalize($q) : null,
                'filters_count' => $filtersCount,
                'result_count' => $paginator->total(),
                'sort' => $sort,
            ]);
        }

        return ApiResponse::paginated($paginator, ListingCardResource::class);
    }

    public function show(Request $request, string $listing, AnalyticsRecorder $analytics): JsonResponse
    {
        $model = Listing::query()
            ->published()
            ->where('public_id', $listing)
            ->with([
                'brand', 'model', 'governorate', 'area', 'color', 'bodyType',
                'fuelType', 'transmission', 'condition', 'user', 'primaryImage',
                'images' => fn ($query) => $query->where('processing_status', 'ready'),
            ])
            ->first();

        if ($model === null) {
            throw new DomainException(ErrorCode::LISTING_NOT_FOUND);
        }

        $user = $request->user('sanctum');
        $isFavourited = $user !== null && Favourite::query()
            ->where('user_id', $user->id)
            ->where('listing_id', $model->id)
            ->exists();

        $model->setAttribute('is_favourited', $isFavourited);

        $viewerKey = $user !== null
            ? 'u'.$user->id
            : 'g'.hash('sha256', ($request->ip() ?? '').'|'.($request->userAgent() ?? ''));

        $cacheKey = 'listing_view:'.$model->id.':'.$viewerKey;

        if (Cache::add($cacheKey, 1, 86400)) {
            Listing::query()->whereKey($model->id)->increment('views_count');
            $model->setAttribute('views_count', (int) $model->views_count + 1);

            $analytics->record('listing_viewed', $user?->id, $model->id, [
                'source' => $request->query('source'),
            ]);
        }

        return ApiResponse::success(ListingDetailResource::make($model)->resolve());
    }

    private function applySort(Builder $query, string $sort, string $normalizedQuery): void
    {
        match ($sort) {
            'price_asc' => $query->orderBy('price')->orderByDesc('id'),
            'price_desc' => $query->orderByDesc('price')->orderByDesc('id'),
            'year_desc' => $query->orderByDesc('year')->orderByDesc('id'),
            'mileage_asc' => $query->orderBy('mileage')->orderByDesc('id'),
            'relevance' => $normalizedQuery !== ''
                ? $query->orderByRaw('MATCH(search_text) AGAINST (? IN NATURAL LANGUAGE MODE) DESC', [$normalizedQuery])->orderByDesc('published_at')->orderByDesc('id')
                : $query->orderByDesc('published_at')->orderByDesc('id'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };
    }
}
