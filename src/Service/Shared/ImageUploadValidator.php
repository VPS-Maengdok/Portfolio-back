<?php

namespace App\Service\Shared;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class ImageUploadValidator
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const ERROR_INVALID_UPLOAD = 'upload.invalid';
    public const ERROR_INVALID_SIZE = 'upload.invalid_size';
    public const ERROR_UNSUPPORTED_TYPE = 'upload.unsupported_type';
    public const ERROR_INVALID_IMAGE = 'upload.invalid_image';
    public const ERROR_INVALID_DIMENSIONS = 'upload.invalid_dimensions';
    public const MAX_DIMENSION = 6000;
    public const MAX_PIXELS = 24000000;

    public const ALLOWED_TYPES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    public function validate(UploadedFile $file): array
    {
        if (!$file->isValid()) {
            throw new BadRequestHttpException(self::ERROR_INVALID_UPLOAD);
        }

        $size = $file->getSize();
        if ($size === false || $size <= 0 || $size > self::MAX_BYTES) {
            throw new UnprocessableEntityHttpException(self::ERROR_INVALID_SIZE);
        }

        $mime = $file->getMimeType();
        if (!isset(self::ALLOWED_TYPES[$mime])) {
            throw new UnprocessableEntityHttpException(self::ERROR_UNSUPPORTED_TYPE);
        }

        $info = @getimagesize($file->getPathname());
        if ($info === false || ($info['mime'] ?? null) !== $mime || $info[0] < 1 || $info[1] < 1) {
            throw new UnprocessableEntityHttpException(self::ERROR_INVALID_IMAGE);
        }

        if ($info[0] > self::MAX_DIMENSION || $info[1] > self::MAX_DIMENSION || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new UnprocessableEntityHttpException(self::ERROR_INVALID_DIMENSIONS);
        }

        return [
            'mime' => $mime,
            'extension' => self::ALLOWED_TYPES[$mime],
            'size' => $size,
            'width' => $info[0],
            'height' => $info[1],
        ];
    }
}
