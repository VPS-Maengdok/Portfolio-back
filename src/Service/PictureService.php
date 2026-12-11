<?php

namespace App\Service;

use App\DTO\PictureDTO;
use App\Entity\Picture;
use App\Service\Shared\ImageUploadValidator;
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
        private readonly PictureFileStorage     $storage,
    ) {}

    public function create(PictureDTO $dto, UploadedFile $file): Picture
    {
        $image = $this->imageValidator->validate($file);

        $picture = (new Picture())->setSlug($dto->slug);
        $this->relationService->setRelations($picture, $dto);

        $newPath = $this->storeFile($picture, $file, $image, (int) $dto->project);

        $this->em->persist($picture);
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

    private function storeFile(Picture $picture, UploadedFile $file, array $image, int $projectId): string
    {
        $sha256 = hash_file('sha256', $file->getPathname());
        $path = $this->storage->store($file, $projectId, $image['extension']);

        $picture
            ->setLabel(basename($path))
            ->setPath($path)
            ->setBytesSize($image['size'])
            ->setMimeType($image['mime'])
            ->setWidth($image['width'])
            ->setHeight($image['height'])
            ->setSha256($sha256);

        return $path;
    }

    private function flushOrDiscard(?string $newPath): void
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            $this->storage->delete($newPath);

            throw new ConflictHttpException(self::ERROR_DUPLICATE);
        } catch (\Throwable $exception) {
            $this->storage->delete($newPath);

            throw $exception;
        }
    }
}
