<?php

namespace App\Domain\Media\Services;

class ImageProcessor
{
    /**
     * @return array<string, array{binary: string, width: int, height: int, size: int}>
     */
    public function process(string $sourceBinary, ?string $sourcePath = null): array
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            throw new \RuntimeException('gd_unavailable');
        }

        $info = @getimagesizefromstring($sourceBinary);

        if ($info === false) {
            throw new \RuntimeException('decode_failed');
        }

        $source = @imagecreatefromstring($sourceBinary);

        if ($source === false) {
            throw new \RuntimeException('decode_failed');
        }

        $source = $this->autoOrient($source, $sourcePath);

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $results = [];

        foreach ((array) config('media.variants', []) as $name => $settings) {
            $maxSide = (int) ($settings['max_side'] ?? 1600);
            $quality = (int) ($settings['quality'] ?? 80);
            $scale = min(1, $maxSide / max($sourceWidth, $sourceHeight));
            $width = max(1, (int) round($sourceWidth * $scale));
            $height = max(1, (int) round($sourceHeight * $scale));

            $target = imagecreatetruecolor($width, $height);
            imagealphablending($target, false);
            imagesavealpha($target, true);
            $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
            imagefilledrectangle($target, 0, 0, $width, $height, $transparent);

            imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

            $tmp = tempnam(sys_get_temp_dir(), 'webp_');

            if ($tmp === false) {
                imagedestroy($target);
                throw new \RuntimeException('temp_file_failed');
            }

            imagewebp($target, $tmp, $quality);
            $binary = file_get_contents($tmp);
            @unlink($tmp);
            imagedestroy($target);

            if ($binary === false || $binary === '') {
                throw new \RuntimeException('encode_failed');
            }

            $outInfo = @getimagesizefromstring($binary);

            if ($outInfo === false || ($outInfo['mime'] ?? null) !== 'image/webp') {
                throw new \RuntimeException('invalid_output');
            }

            $results[$name] = [
                'binary' => $binary,
                'width' => (int) $outInfo[0],
                'height' => (int) $outInfo[1],
                'size' => strlen($binary),
            ];
        }

        imagedestroy($source);

        return $results;
    }

    private function autoOrient(\GdImage $image, ?string $sourcePath): \GdImage
    {
        if ($sourcePath === null || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($sourcePath);

        if (! is_array($exif) || ! isset($exif['Orientation'])) {
            return $image;
        }

        $rotated = match ((int) $exif['Orientation']) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };

        if ($rotated !== false && $rotated instanceof \GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }
}
