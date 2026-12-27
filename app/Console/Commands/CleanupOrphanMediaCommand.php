<?php

namespace App\Console\Commands;

use App\Domain\Media\Enums\ImageProcessingStatus;
use App\Domain\Media\Models\ListingImage;
use App\Domain\Media\Services\MediaStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupOrphanMediaCommand extends Command
{
    protected $signature = 'media:cleanup-orphans';

    protected $description = 'Remove orphaned temporary files, purge old soft-deleted images, and fail stuck jobs';

    public function handle(MediaStorage $storage): int
    {
        $retentionDays = max(1, (int) config('media.orphan_retention_days', 7));
        $timeoutMinutes = max(1, (int) config('media.processing_timeout_minutes', 30));

        $purged = 0;

        ListingImage::withTrashed()
            ->whereNotNull('deleted_at')
            ->where('deleted_at', '<', now()->subDays($retentionDays))
            ->select('id')
            ->chunkById(200, function ($images) use (&$purged, $storage): void {
                foreach ($images as $image) {
                    $model = ListingImage::withTrashed()->find($image->id);

                    if ($model === null) {
                        continue;
                    }

                    $paths = array_values($model->variants ?? []);

                    if ($paths !== []) {
                        $storage->deletePaths((string) $model->disk, $paths);
                    }

                    if ($model->original_path !== null) {
                        $storage->deleteTemporary($model->original_path);
                    }

                    $model->forceDelete();
                    $purged++;
                }
            });

        $stuck = 0;

        ListingImage::query()
            ->where('processing_status', ImageProcessingStatus::Processing->value)
            ->where('updated_at', '<', now()->subMinutes($timeoutMinutes))
            ->select('id')
            ->chunkById(200, function ($images) use (&$stuck): void {
                foreach ($images as $image) {
                    $updated = ListingImage::query()
                        ->whereKey($image->id)
                        ->where('processing_status', ImageProcessingStatus::Processing->value)
                        ->update([
                            'processing_status' => ImageProcessingStatus::Failed->value,
                            'failure_code' => 'processing_timeout',
                            'processed_at' => now(),
                        ]);

                    $stuck += $updated;
                }
            });

        $removedTmp = 0;
        $prefix = trim((string) config('media.tmp_prefix', 'tmp/listings'), '/');
        $private = Storage::disk((string) config('media.private_disk', 'local'));
        $referenced = ListingImage::withTrashed()
            ->whereNotNull('original_path')
            ->pluck('original_path')
            ->flip();

        foreach ($private->allFiles($prefix) as $file) {
            if (! $referenced->has($file)) {
                $private->delete($file);
                $removedTmp++;
            }
        }

        $this->info("Purged images: {$purged}; stuck failed: {$stuck}; temp removed: {$removedTmp}");

        return self::SUCCESS;
    }
}
