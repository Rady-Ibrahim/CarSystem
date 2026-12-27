<?php

namespace App\Domain\Media\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class MediaStorage
{
    public function publicDisk(): Filesystem
    {
        return Storage::disk((string) config('media.public_disk', 'public'));
    }

    public function privateDisk(): Filesystem
    {
        return Storage::disk((string) config('media.private_disk', 'local'));
    }

    public function storeTemporary(UploadedFile $file, string $listingPublicId, string $imagePublicId): string
    {
        $path = sprintf('%s/%s/%s/source', trim((string) config('media.tmp_prefix', 'tmp/listings'), '/'), $listingPublicId, $imagePublicId);

        $this->privateDisk()->put($path, file_get_contents($file->getRealPath()));

        return $path;
    }

    public function storeVariant(string $listingPublicId, string $imagePublicId, string $variant, string $binary): string
    {
        $path = sprintf('%s/%s/%s/%s.webp', trim((string) config('media.output_prefix', 'listings'), '/'), $listingPublicId, $imagePublicId, $variant);

        $this->publicDisk()->put($path, $binary, [
            'visibility' => 'public',
            'ContentType' => 'image/webp',
            'CacheControl' => 'public, max-age=31536000, immutable',
        ]);

        return $path;
    }

    public function readTemporary(?string $path): string
    {
        if ($path === null || $path === '') {
            throw new \RuntimeException('missing_temporary_file');
        }

        $binary = $this->privateDisk()->get($path);

        if ($binary === null) {
            throw new \RuntimeException('temporary_file_not_found');
        }

        return $binary;
    }

    public function deleteTemporary(?string $path): void
    {
        if ($path !== null && $path !== '') {
            $this->privateDisk()->delete($path);
        }
    }

    /**
     * @param  array<string, string>  $paths
     */
    public function deletePaths(string $disk, array $paths): void
    {
        if ($paths !== []) {
            Storage::disk($disk)->delete(array_values($paths));
        }
    }
}
