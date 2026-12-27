<?php

namespace App\Domain\Media\Jobs;

use App\Domain\Media\Enums\ImageProcessingStatus;
use App\Domain\Media\Models\ListingImage;
use App\Domain\Media\Services\ImagePipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessListingImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public int $timeout = 120;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $imageId)
    {
        $this->onQueue('media');
    }

    public function handle(ImagePipeline $pipeline): void
    {
        $image = ListingImage::withTrashed()->find($this->imageId);

        if (! $image || $image->processing_status === ImageProcessingStatus::Ready) {
            return;
        }

        try {
            $pipeline->process($image);
        } catch (\Throwable $e) {
            $image->refresh();

            if ($image->processing_status !== ImageProcessingStatus::Ready) {
                $image->forceFill([
                    'processing_status' => ImageProcessingStatus::Failed,
                    'failure_code' => $this->failureCode($e),
                    'processed_at' => now(),
                ])->save();
            }

            Log::error('Listing image processing failed', [
                'image_id' => $this->imageId,
                'failure_code' => $this->failureCode($e),
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function failureCode(\Throwable $e): string
    {
        return match ($e->getMessage()) {
            'gd_unavailable' => 'gd_unavailable',
            'decode_failed' => 'decode_failed',
            'missing_temporary_file', 'temporary_file_not_found' => 'source_missing',
            'encode_failed', 'temp_file_failed', 'invalid_output' => 'encode_failed',
            default => 'processing_failed',
        };
    }
}
