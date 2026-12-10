<?php

namespace App\Service;

use App\DTO\PictureDTO;
use App\Entity\Picture;
use App\Service\Shared\ImageUploadValidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class PictureService
{
    public function __construct(
        private readonly RelationService            $relationService,
        private readonly EntityManagerInterface     $em,
        private readonly Filesystem                 $filesystem,
        private readonly ImageUploadValidator       $imageValidator,
        #[Autowire('%app.upload_dir%')]
        private readonly string                     $uploadDir
    ) {}

    public function create(PictureDTO $dto, UploadedFile $file): Picture
    {
        // Validate the file before touching the database or the disk.
        $image = $this->imageValidator->validate($file);

        $hydratedPicture = $this->hydratePicture(new Picture(), $dto);

        $this->relationService->setRelations($hydratedPicture, $dto);
        $this->uploadFile($file, $dto, $hydratedPicture, $image);

        $this->em->persist($hydratedPicture);
        $this->em->flush();

        return $hydratedPicture;
    }

    public function update(Picture $picture, PictureDTO $dto, ?UploadedFile $file = null): Picture
    {
        // Validate first: the current file must survive a rejected upload.
        $image = $file ? $this->imageValidator->validate($file) : null;

        $hydratedPicture = $this->hydratePicture($picture, $dto);
        $this->relationService->setRelations($hydratedPicture, $dto);

        if ($file) {
            $this->deleteFile($picture);
            $this->uploadFile($file, $dto, $hydratedPicture, $image);
        }

        $this->em->flush();

        return $hydratedPicture;
    }

    public function delete(Picture $picture): void
    {
        $this->deleteFile($picture);
        $this->em->remove($picture);
        $this->em->flush();
    }

    /**
     * @param array{extension: string, size: int, width: int, height: int} $image
     */
    private function uploadFile(UploadedFile $file, PictureDTO $dto, Picture $picture, array $image): void
    {
        // $dto->project is validated as a positive int: cast again so no other value can reach the path.
        $projectId = (int) $dto->project;
        $relativeDir = "projects/{$projectId}";
        $path = $this->uploadDir . '/' . $relativeDir . '/';
        $this->verifyDirectory($path);

        $sha256 = hash_file('sha256', $file->getPathname());
        // File name fully generated server side: neither the client name nor the slug is used.
        $fileName = sprintf('%s.%s', bin2hex(random_bytes(16)), $image['extension']);

        $file->move($path, $fileName);

        $picture
            ->setLabel($fileName)
            ->setPath("{$relativeDir}/{$fileName}")
            ->setBytesSize($image['size'])
            ->setMimeType($image['extension'])
            ->setWidth($image['width'])
            ->setHeight($image['height'])
            ->setSha256($sha256);
    }

    private function verifyDirectory(string $path): void {
        if (!$this->filesystem->exists($path)) {
            $this->filesystem->mkdir($path);
        }
    }

    private function deleteFile(Picture $picture): void
    {
        $relative = (string) $picture->getPath();

        // Never delete outside of the upload directory, whatever is stored in the database.
        if ($relative === '' || str_contains($relative, '..') || str_starts_with($relative, '/')) {
            return;
        }

        $filePath = $this->uploadDir . '/' . $relative;
        if ($this->filesystem->exists($filePath)) {
            $this->filesystem->remove($filePath);
        }
    }

    private function hydratePicture(Picture $picture, PictureDTO $dto): Picture
    {
        return $picture
            ->setSlug($dto->slug)
            ->setWidth($dto->width)
            ->setHeight($dto->height);
    }
}
