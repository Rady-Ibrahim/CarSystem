<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Auth\Models\User;
use App\Domain\Listings\Models\Listing;
use App\Domain\Media\Models\ListingImage;
use App\Domain\Media\Services\ImagePipeline;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReorderImagesRequest;
use App\Http\Requests\Api\V1\UploadImageRequest;
use App\Http\Resources\Api\V1\OwnerImageResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ListingImageController extends Controller
{
    public function upload(UploadImageRequest $request, string $listing, ImagePipeline $pipeline): JsonResponse
    {
        $model = $this->resolveOwned($request, $listing);
        $image = $pipeline->upload($model, $request->file('image'));

        return ApiResponse::message([
            'id' => $image->public_id,
            'processing_status' => 'pending',
        ], __('api.messages.image_uploaded'), 202);
    }

    public function reorder(ReorderImagesRequest $request, string $listing, ImagePipeline $pipeline): JsonResponse
    {
        $model = $this->resolveOwned($request, $listing);
        $pipeline->reorder($model, array_values($request->validated('image_ids')));

        return ApiResponse::message(
            ['images' => $this->imagesPayload($model)],
            __('api.messages.image_reordered'),
        );
    }

    public function primary(Request $request, string $listing, string $image, ImagePipeline $pipeline): JsonResponse
    {
        $model = $this->resolveOwned($request, $listing);
        $imageModel = $this->resolveImage($model, $image);
        $pipeline->setPrimary($model, $imageModel);

        return ApiResponse::message(
            ['images' => $this->imagesPayload($model)],
            __('api.messages.image_primary_set'),
        );
    }

    public function destroy(Request $request, string $listing, string $image, ImagePipeline $pipeline): Response
    {
        $model = $this->resolveOwned($request, $listing);
        $imageModel = $this->resolveImage($model, $image);
        $pipeline->delete($model, $imageModel);

        return response()->noContent();
    }

    public function retry(Request $request, string $listing, string $image, ImagePipeline $pipeline): JsonResponse
    {
        $model = $this->resolveOwned($request, $listing);
        $imageModel = $this->resolveImage($model, $image);
        $pipeline->retry($model, $imageModel);

        return ApiResponse::message([
            'id' => $imageModel->public_id,
            'processing_status' => 'pending',
        ], __('api.messages.image_retry_queued'));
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

    private function resolveImage(Listing $listing, string $publicId): ListingImage
    {
        $image = ListingImage::query()
            ->where('listing_id', $listing->id)
            ->where('public_id', $publicId)
            ->first();

        if ($image === null) {
            throw new DomainException(ErrorCode::NOT_FOUND);
        }

        return $image;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function imagesPayload(Listing $listing): array
    {
        $fresh = Listing::withTrashed()->whereKey($listing->id)->firstOrFail();
        $fresh->load('images');

        return OwnerImageResource::collection($fresh->images)->resolve();
    }
}
