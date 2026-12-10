<?php

namespace App\Service\Shared;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Checks an uploaded picture from its real content (never from the client file name or
 * declared type). SVG is refused on purpose: it can embed scripts and is served statically.
 */
final class ImageUploadValidator
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** Real MIME type => extension used on disk. */
    public const ALLOWED_TYPES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    /**
     * @return array{extension: string, size: int, width: int, height: int}
     */
    public function validate(UploadedFile $file): array
    {
        if (!$file->isValid()) {
            throw new BadRequestHttpException('Invalid upload.');
        }

        $size = $file->getSize();
        if ($size === false || $size <= 0 || $size > self::MAX_BYTES) {
            throw new UnprocessableEntityHttpException(sprintf('The file must not be empty nor exceed %d bytes.', self::MAX_BYTES));
        }

        // Content based detection (finfo), not the client supplied type.
        $mime = $file->getMimeType();
        if (!isset(self::ALLOWED_TYPES[$mime])) {
            throw new UnprocessableEntityHttpException('Unsupported file type. Allowed: png, jpeg, webp.');
        }

        // The content must really be a decodable image of the detected type.
        $info = @getimagesize($file->getPathname());
        if ($info === false || ($info['mime'] ?? null) !== $mime || $info[0] < 1 || $info[1] < 1) {
            throw new UnprocessableEntityHttpException('The file is not a valid image.');
        }

        return [
            'extension' => self::ALLOWED_TYPES[$mime],
            'size' => $size,
            'width' => $info[0],
            'height' => $info[1],
        ];
    }
}
