<?php

namespace App\Service\Shared;

use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class ImageWebpConverter
{
    public const ERROR_CONVERSION_FAILED = 'picture.conversion_failed';

    public const MAX_WIDTH = 1600;
    public const QUALITY = 82;
    public const MIME = 'image/webp';
    public const EXTENSION = 'webp';

    public function convert(UploadedFile $source, array $image): array
    {
        if (!function_exists('imagewebp')) {
            throw new UnprocessableEntityHttpException(self::ERROR_CONVERSION_FAILED);
        }

        $input = $this->decode($source->getPathname(), $image['mime']);
        $resized = null;
        $target = null;

        try {
            $width = imagesx($input);
            $height = imagesy($input);

            if ($width > self::MAX_WIDTH) {
                $newWidth = self::MAX_WIDTH;
                $newHeight = max(1, (int) round($height * self::MAX_WIDTH / $width));
                $resized = imagescale($input, $newWidth, $newHeight, IMG_BICUBIC);

                if ($resized === false) {
                    throw new UnprocessableEntityHttpException(self::ERROR_CONVERSION_FAILED);
                }

                $width = $newWidth;
                $height = $newHeight;
            }

            $canvas = $resized ?? $input;
            imagepalettetotruecolor($canvas);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);

            $target = tempnam(sys_get_temp_dir(), 'webp');
            if ($target === false) {
                throw new UnprocessableEntityHttpException(self::ERROR_CONVERSION_FAILED);
            }

            if (!@imagewebp($canvas, $target, self::QUALITY)) {
                throw new UnprocessableEntityHttpException(self::ERROR_CONVERSION_FAILED);
            }

            $bytes = filesize($target);
            $sha256 = hash_file('sha256', $target);
            if ($bytes === false || $bytes <= 0 || $sha256 === false) {
                throw new UnprocessableEntityHttpException(self::ERROR_CONVERSION_FAILED);
            }

            $file = new File($target);
            $target = null;

            return [
                'file' => $file,
                'mime' => self::MIME,
                'extension' => self::EXTENSION,
                'size' => $bytes,
                'width' => $width,
                'height' => $height,
                'sha256' => $sha256,
            ];
        } finally {
            if ($target !== null && is_file($target)) {
                @unlink($target);
            }
        }
    }

    private function decode(string $path, string $mime): \GdImage
    {
        $decoder = match ($mime) {
            'image/png' => 'imagecreatefrompng',
            'image/jpeg' => 'imagecreatefromjpeg',
            'image/webp' => 'imagecreatefromwebp',
            default => null,
        };

        if ($decoder === null || !function_exists($decoder)) {
            throw new UnprocessableEntityHttpException(self::ERROR_CONVERSION_FAILED);
        }

        $image = @$decoder($path);

        if (!$image instanceof \GdImage) {
            throw new UnprocessableEntityHttpException(self::ERROR_CONVERSION_FAILED);
        }

        return $image;
    }
}
