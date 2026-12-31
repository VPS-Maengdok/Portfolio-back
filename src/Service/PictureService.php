<?php

namespace App\Service;

use App\DTO\I18n\PictureI18nDTO;
use App\DTO\PictureDTO;
use App\Entity\Locale;
use App\Entity\Picture;
use App\Entity\PictureI18n;
use App\Service\Shared\ImageUploadValidator;
use App\Service\Shared\ImageWebpConverter;
use App\Service\Shared\PictureFileStorage;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PictureService
{
    public const ERROR_DUPLICATE = 'picture.duplicate';

    public function __construct(
        private readonly RelationService        $relationService,
        private readonly EntityManagerInterface $em,
        private readonly ImageUploadValidator   $imageValidator,
        private readonly ImageWebpConverter     $imageConverter,
        private readonly PictureFileStorage     $storage,
        private readonly I18nService            $i18nService,
    ) {}

    public function create(PictureDTO $dto, UploadedFile $file): Picture
    {
        $image = $this->imageValidator->validate($file);

        $picture = (new Picture())->setSlug($dto->slug);
        $this->relationService->setRelations($picture, $dto);

        $newPath = $this->storeFile($picture, $file, $image, (int) $dto->project);

        $this->em->persist($picture);

        try {
            $this->i18nService->setCollectionOnCreate(
                $picture,
                $dto->i18n ?? [],
                fn () => new PictureI18n(),
                fn (PictureI18n $i18n, PictureI18nDTO $i18nDTO, Locale $locale) => $this->hydratePictureI18n($i18n, $i18nDTO, $locale)
            );
        } catch (\Throwable $exception) {
            $this->storage->delete($newPath);

            throw $exception;
        }

        $this->flushOrDiscard($newPath);

        return $picture;
    }

    public function update(Picture $picture, PictureDTO $dto, ?UploadedFile $file = null): Picture
    {
        $image = $file ? $this->imageValidator->validate($file) : null;
        $oldPath = $picture->getPath();

        $this->relationService->setRelations($picture, $dto);

        $newPath = null;
        if ($file) {
            $newPath = $this->storeFile($picture, $file, $image, (int) $dto->project);
        }

        try {
            $this->upsertTranslations($picture, $dto->i18n ?? []);
        } catch (\Throwable $exception) {
            $this->storage->delete($newPath);

            throw $exception;
        }

        $this->flushOrDiscard($newPath);

        if ($newPath !== null) {
            $this->storage->delete($oldPath);
        }

        return $picture;
    }

    public function delete(Picture $picture): void
    {
        $path = $picture->getPath();

        $this->em->remove($picture);
        $this->em->flush();

        $this->storage->delete($path);
    }

    private function upsertTranslations(Picture $picture, array $translations): void
    {
        $new = [];

        foreach ($translations as $translation) {
            $existing = null;
            foreach ($picture->getI18n() as $candidate) {
                if ($candidate->getLocale()?->getId() === $translation->locale) {
                    $existing = $candidate;
                    break;
                }
            }

            if ($existing !== null) {
                $existing->setAlt($translation->alt);
            } else {
                $new[] = $translation;
            }
        }

        $this->i18nService->setCollectionOnCreate(
            $picture,
            $new,
            fn () => new PictureI18n(),
            fn (PictureI18n $i18n, PictureI18nDTO $i18nDTO, Locale $locale) => $this->hydratePictureI18n($i18n, $i18nDTO, $locale)
        );
    }

    private function hydratePictureI18n(PictureI18n $i18n, PictureI18nDTO $dto, Locale $locale): PictureI18n
    {
        return $i18n
            ->setAlt($dto->alt)
            ->setLocale($locale);
    }

    private function storeFile(Picture $picture, UploadedFile $file, array $validated, int $projectId): string
    {
        $image = $this->imageConverter->convert($file, $validated);

        try {
            $path = $this->storage->store($image['file'], $projectId, $image['extension']);
        } finally {
            if (is_file($image['file']->getPathname())) {
                @unlink($image['file']->getPathname());
            }
        }

        $picture
            ->setLabel(basename($path))
            ->setPath($path)
            ->setBytesSize($image['size'])
            ->setMimeType($image['mime'])
            ->setWidth($image['width'])
            ->setHeight($image['height'])
            ->setSha256($image['sha256']);

        return $path;
    }

    private function flushOrDiscard(?string $newPath): void
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $exception) {
            $this->storage->delete($newPath);

            throw match (true) {
                str_contains($exception->getMessage(), 'uniq_picture_i18n_locale') => new ConflictHttpException('i18n.duplicate', $exception),
                default => new ConflictHttpException(self::ERROR_DUPLICATE),
            };
        } catch (\Throwable $exception) {
            $this->storage->delete($newPath);

            throw $exception;
        }
    }
}
