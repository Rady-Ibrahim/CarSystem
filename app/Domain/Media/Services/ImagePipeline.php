<?php

namespace App\Domain\Media\Services;

use App\Domain\Admin\Services\SettingsService;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Exceptions\InvalidStatusTransitionException;
use App\Domain\Listings\Models\Listing;
use App\Domain\Listings\Services\ListingWorkflow;
use App\Domain\Media\Enums\ImageProcessingStatus;
use App\Domain\Media\Jobs\ProcessListingImageJob;
use App\Domain\Media\Models\ListingImage;
use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class ImagePipeline
{
    public function __construct(
        private readonly ImageValidator $validator,
        private readonly ImageProcessor $processor,
        private readonly MediaStorage $storage,
        private readonly ListingWorkflow $workflow,
        private readonly SettingsService $settings,
    ) {}

    public function upload(Listing $listing, UploadedFile $file): ListingImage
    {
        $this->validator->validate($file);

        $image = DB::transaction(function () use ($listing, $file): ListingImage {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->allowsImageChanges()) {
                throw new InvalidStatusTransitionException;
            }

            $limits = $this->settings->all();
            $max = (int) ($limits['images_max'] ?? config('listings.limits.images_max', 15));
            $count = ListingImage::query()->where('listing_id', $locked->id)->count();

            if ($count >= $max) {
                throw new DomainException(ErrorCode::IMAGE_LIMIT_EXCEEDED);
            }

            $nextSort = $count === 0 ? 0 : ((int) ListingImage::query()->where('listing_id', $locked->id)->max('sort_order')) + 1;

            $image = ListingImage::query()->create([
                'listing_id' => $locked->id,
                'disk' => (string) config('media.public_disk', 'public'),
                'sort_order' => $nextSort,
                'is_primary' => false,
                'processing_status' => ImageProcessingStatus::Pending,
            ]);

            $path = $this->storage->storeTemporary($file, $locked->public_id, $image->public_id);
            $image->forceFill(['original_path' => $path])->save();

            if ($locked->status === ListingStatus::Published) {
                $this->workflow->reopenPublishedForReview($locked->id, (int) $locked->user_id, 'edit_requires_review');
            }

            return $image->fresh();
        });

        ProcessListingImageJob::dispatch($image->id);

        return $image->fresh();
    }

    public function process(ListingImage $image): void
    {
        $image->refresh();

        if ($image->trashed() || $image->processing_status === ImageProcessingStatus::Ready) {
            return;
        }

        if ($image->processing_status === ImageProcessingStatus::Processing && $image->updated_at?->gt(now()->subMinutes(5))) {
            return;
        }

        $image->forceFill(['processing_status' => ImageProcessingStatus::Processing])->save();

        $binary = $this->storage->readTemporary($image->original_path);
        $tmpSource = tempnam(sys_get_temp_dir(), 'src_');

        if ($tmpSource === false) {
            throw new \RuntimeException('temp_file_failed');
        }

        file_put_contents($tmpSource, $binary);

        try {
            $variants = $this->processor->process($binary, $tmpSource);
        } finally {
            @unlink($tmpSource);
        }

        $publicDisk = (string) config('media.public_disk', 'public');
        $listingPublicId = (string) $image->listing()->value('public_id');
        $paths = [];

        foreach ($variants as $name => $variant) {
            $paths[$name] = $this->storage->storeVariant($listingPublicId, $image->public_id, $name, $variant['binary']);
        }

        $large = $variants['large'] ?? reset($variants);
        $sizeBytes = max(array_map(static fn (array $variant) => $variant['size'], $variants));

        DB::transaction(function () use ($image, $paths, $publicDisk, $large, $sizeBytes): void {
            $locked = Listing::query()->whereKey($image->listing_id)->lockForUpdate()->firstOrFail();
            $fresh = ListingImage::withTrashed()->whereKey($image->id)->lockForUpdate()->firstOrFail();

            if ($fresh->trashed() || $fresh->processing_status === ImageProcessingStatus::Ready) {
                return;
            }

            $originalTempPath = $fresh->original_path;

            $hasPrimary = ListingImage::query()
                ->where('listing_id', $locked->id)
                ->where('is_primary', true)
                ->where('processing_status', ImageProcessingStatus::Ready->value)
                ->where('id', '!=', $fresh->id)
                ->exists();

            $fresh->forceFill([
                'disk' => $publicDisk,
                'variants' => $paths,
                'mime' => 'image/webp',
                'size_bytes' => $sizeBytes,
                'width' => (int) $large['width'],
                'height' => (int) $large['height'],
                'processing_status' => ImageProcessingStatus::Ready,
                'failure_code' => null,
                'processed_at' => now(),
                'original_path' => null,
                'is_primary' => $hasPrimary ? $fresh->is_primary : true,
            ]);

            $fresh->save();

            $this->storage->deleteTemporary($originalTempPath);
        });
    }

    /**
     * @param  array<int, string>  $publicIds
     */
    public function reorder(Listing $listing, array $publicIds): void
    {
        DB::transaction(function () use ($listing, $publicIds): void {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->allowsImageChanges()) {
                throw new InvalidStatusTransitionException;
            }

            $images = ListingImage::query()
                ->where('listing_id', $locked->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('public_id');

            if (count($publicIds) !== $images->count() || count(array_unique($publicIds)) !== count($publicIds)) {
                throw DomainException::validation(['image_ids' => ['يجب إرسال جميع صور الإعلان بترتيب كامل.']]);
            }

            foreach ($publicIds as $index => $publicId) {
                if (! $images->has($publicId)) {
                    throw DomainException::validation(['image_ids' => ['قائمة الصور تحتوي على معرّف غير صالح.']]);
                }

                $images->get($publicId)->forceFill(['sort_order' => $index])->save();
            }

            if ($locked->status === ListingStatus::Published) {
                $this->workflow->reopenPublishedForReview($locked->id, (int) $locked->user_id, 'edit_requires_review');
            }
        });
    }

    public function setPrimary(Listing $listing, ListingImage $image): void
    {
        DB::transaction(function () use ($listing, $image): void {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->allowsImageChanges()) {
                throw new InvalidStatusTransitionException;
            }

            $fresh = ListingImage::query()
                ->where('listing_id', $locked->id)
                ->whereKey($image->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($fresh->processing_status !== ImageProcessingStatus::Ready) {
                throw DomainException::validation(['image' => ['الصورة غير جاهزة بعد.']]);
            }

            if ($fresh->is_primary) {
                return;
            }

            ListingImage::query()
                ->where('listing_id', $locked->id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            $fresh->forceFill(['is_primary' => true])->save();

            if ($locked->status === ListingStatus::Published) {
                $this->workflow->reopenPublishedForReview($locked->id, (int) $locked->user_id, 'edit_requires_review');
            }
        });
    }

    public function delete(Listing $listing, ListingImage $image): void
    {
        $paths = [];
        $disk = null;

        DB::transaction(function () use ($listing, $image, &$paths, &$disk): void {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->allowsImageChanges()) {
                throw new InvalidStatusTransitionException;
            }

            $fresh = ListingImage::query()
                ->where('listing_id', $locked->id)
                ->whereKey($image->id)
                ->lockForUpdate()
                ->firstOrFail();

            $wasPrimary = (bool) $fresh->is_primary;
            $disk = $fresh->disk;
            $paths = array_values($fresh->variants ?? []);

            if ($fresh->original_path) {
                $this->storage->deleteTemporary($fresh->original_path);
            }

            if ($wasPrimary) {
                $fresh->forceFill(['is_primary' => false])->save();
            }

            $fresh->delete();

            $remaining = ListingImage::query()
                ->where('listing_id', $locked->id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($remaining as $index => $item) {
                if ((int) $item->sort_order !== $index) {
                    $item->forceFill(['sort_order' => $index])->save();
                }
            }

            if ($wasPrimary) {
                $nextPrimary = $remaining->first(fn (ListingImage $item) => $item->processing_status === ImageProcessingStatus::Ready);

                if ($nextPrimary) {
                    $nextPrimary->forceFill(['is_primary' => true])->save();
                }
            }

            if ($locked->status === ListingStatus::Published) {
                $this->workflow->reopenPublishedForReview($locked->id, (int) $locked->user_id, 'edit_requires_review');
            }
        });

        if ($disk !== null && $paths !== []) {
            $this->storage->deletePaths($disk, $paths);
        }
    }

    public function retry(Listing $listing, ListingImage $image): void
    {
        $fresh = ListingImage::query()
            ->where('listing_id', $listing->id)
            ->whereKey($image->id)
            ->firstOrFail();

        if ($fresh->processing_status !== ImageProcessingStatus::Failed) {
            throw DomainException::validation(['image' => ['يمكن إعادة معالجة الصور الفاشلة فقط.']]);
        }

        $fresh->forceFill([
            'processing_status' => ImageProcessingStatus::Pending,
            'failure_code' => null,
        ])->save();

        ProcessListingImageJob::dispatch($fresh->id);
    }
}
