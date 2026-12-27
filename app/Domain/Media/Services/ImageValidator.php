<?php

namespace App\Domain\Media\Services;

use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use Illuminate\Http\UploadedFile;

class ImageValidator
{
    /**
     * @return array{mime: string, width: int, height: int}
     */
    public function validate(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            throw DomainException::validation(['image' => ['الملف المرفوع غير صالح.']]);
        }

        $maxBytes = (int) config('media.max_mb', 10) * 1024 * 1024;

        if ($file->getSize() > $maxBytes) {
            throw new DomainException(ErrorCode::IMAGE_TOO_LARGE);
        }

        $mime = (string) $file->getMimeType();

        if (! in_array($mime, (array) config('media.allowed_mimes', []), true)) {
            throw new DomainException(ErrorCode::IMAGE_INVALID_TYPE);
        }

        $info = @getimagesize($file->getRealPath());

        if ($info === false) {
            throw new DomainException(ErrorCode::IMAGE_INVALID_TYPE);
        }

        [$width, $height] = [(int) $info[0], (int) $info[1]];

        if ($width < 1 || $height < 1) {
            throw new DomainException(ErrorCode::IMAGE_INVALID_TYPE);
        }

        if (
            $width > (int) config('media.max_dimension', 8000)
            || $height > (int) config('media.max_dimension', 8000)
            || ($width * $height) > (int) config('media.max_pixels', 40000000)
        ) {
            throw DomainException::validation(['image' => ['أبعاد الصورة أكبر من المسموح.']]);
        }

        return ['mime' => $mime, 'width' => $width, 'height' => $height];
    }
}
