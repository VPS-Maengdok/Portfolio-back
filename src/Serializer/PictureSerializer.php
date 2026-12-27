<?php

namespace App\Serializer;

use App\Entity\Picture;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class PictureSerializer extends Serializer
{
    public function __construct(
        #[Autowire('%app.public_uploads_base_url%')]
        private readonly string $publicBaseUrl = '',
    ) {}

    public function list(array $pictures, ?int $localeId = null): array
    {
        return array_map(function ($picture) use ($localeId) {
            return $this->details($picture, false, $localeId);
        }, $pictures);
    }

    public function details(Picture $picture, bool $everyLocale = false, ?int $localeId = null): array
    {
        $payload = [
            'id' => $picture->getId(),
            'label' => $picture->getLabel(),
            'slug' => $picture->getSlug(),
            'path' => $picture->getPath(),
            'url' => $this->url($picture->getPath()),
            'mimeType' => $picture->getMimeType(),
            'bytesSize' => $picture->getBytesSize(),
            'width' => $picture->getWidth(),
            'height' => $picture->getHeight(),
            'sha256' => $picture->getSha256(),
            'createdAt' => $picture->getCreatedAt()->format('Y-m-d H:i:s'),
        ];

        if ($everyLocale) {
            $payload['i18n'] = $this->translations($picture);
        } else {
            $payload['alt'] = $this->first18nWithLocale($picture->getI18n(), $localeId)?->getAlt();
        }

        return $payload;
    }

    public function create(Picture $picture): array
    {
        return $this->details($picture, true);
    }

    public function update(Picture $picture): array
    {
        return $this->details($picture, true);
    }

    private function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return rtrim($this->publicBaseUrl, '/') . '/' . ltrim($path, '/');
    }

    private function translations(Picture $picture): array
    {
        $translations = array_values(array_map(static fn ($translation): array => [
            'id' => $translation->getId(),
            'alt' => $translation->getAlt(),
            'locale' => $translation->getLocale()->getId(),
        ], $picture->getI18n()->toArray()));

        usort($translations, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);

        return $translations;
    }
}
