<?php

namespace App\Tests\Service;

use App\DTO\PictureDTO;
use App\Entity\Picture;
use App\Repository\LocaleRepository;
use App\Service\I18nService;
use App\Service\PictureService;
use App\Service\RelationService;
use App\Service\Shared\ImageUploadValidator;
use App\Service\Shared\ImageWebpConverter;
use App\Service\Shared\PictureFileStorage;
use App\Tests\Support\TemporaryFiles;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class PictureServiceTest extends TestCase
{
    use TemporaryFiles;

    private EntityManagerInterface&MockObject $em;
    private PictureService $service;

    protected function setUp(): void
    {
        $this->setUpWorkDirectory();
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->service = new PictureService(
            $this->createMock(RelationService::class),
            $this->em,
            new ImageUploadValidator(),
            new ImageWebpConverter(),
            new PictureFileStorage(new Filesystem(), $this->uploadDirectory()),
            new I18nService($this->em, $this->createMock(LocaleRepository::class)),
        );
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkDirectory();
    }

    private function dto(string $slug = 'my-photo', int $project = 3): PictureDTO
    {
        $dto = new PictureDTO();
        $dto->slug = $slug;
        $dto->project = $project;

        return $dto;
    }

    private function storedFiles(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->uploadDirectory(), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $files[] = $file->getPathname();
        }

        return $files;
    }

    private function uniqueViolation(): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException($this->createStub(DriverException::class), null);
    }

    public function testCreateStoresFileAndFillsMetadataFromTheFile(): void
    {
        $this->em->expects(self::once())->method('persist');
        $this->em->expects(self::once())->method('flush');

        $picture = $this->service->create($this->dto(), $this->upload($this->pngBytes(), 'evil.php'));

        self::assertSame('image/webp', $picture->getMimeType());
        self::assertSame(1, $picture->getWidth());
        self::assertSame(1, $picture->getHeight());
        self::assertSame('my-photo', $picture->getSlug());
        self::assertMatchesRegularExpression('#^projects/3/[a-f0-9]{32}\.webp$#', $picture->getPath());
        self::assertCount(1, $this->storedFiles());
    }

    public function testCreateStoresAWideJpegAsAScaledWebpWithTheHashOfTheStoredFile(): void
    {
        $image = imagecreatetruecolor(3000, 1500);
        ob_start();
        imagejpeg($image);
        $bytes = (string) ob_get_clean();

        $picture = $this->service->create($this->dto(), $this->upload($bytes, 'big.jpg'));

        $stored = $this->uploadDirectory() . '/' . $picture->getPath();
        self::assertMatchesRegularExpression('#\.webp$#', $picture->getPath());
        self::assertSame('image/webp', $picture->getMimeType());
        self::assertSame(1600, $picture->getWidth());
        self::assertSame(800, $picture->getHeight());
        self::assertSame(hash_file('sha256', $stored), $picture->getSha256());
        self::assertSame(filesize($stored), $picture->getBytesSize());
        self::assertSame([$stored], $this->storedFiles());
    }

    public function testCreateDuplicateReturnsConflictAndRemovesNewFile(): void
    {
        $this->em->method('flush')->willThrowException($this->uniqueViolation());

        try {
            $this->service->create($this->dto(), $this->upload($this->pngBytes()));
            self::fail('A conflict was expected.');
        } catch (ConflictHttpException $exception) {
            self::assertSame(PictureService::ERROR_DUPLICATE, $exception->getMessage());
            self::assertSame(409, $exception->getStatusCode());
        }

        self::assertSame([], $this->storedFiles());
    }

    public function testCreateReportsADuplicateTranslationWithTheI18nKeyAndRemovesNewFile(): void
    {
        $driver = new class ('duplicate key value violates unique constraint "uniq_picture_i18n_locale"') extends \Exception implements DriverException {
            public function getSQLState(): ?string
            {
                return '23505';
            }
        };
        $this->em->method('flush')->willThrowException(new UniqueConstraintViolationException($driver, null));

        try {
            $this->service->create($this->dto(), $this->upload($this->pngBytes()));
            self::fail('A conflict was expected.');
        } catch (ConflictHttpException $exception) {
            self::assertSame('i18n.duplicate', $exception->getMessage());
            self::assertSame(409, $exception->getStatusCode());
        }

        self::assertSame([], $this->storedFiles());
    }

    public function testCreateRemovesNewFileWhenFlushFails(): void
    {
        $this->em->method('flush')->willThrowException(new \RuntimeException('db down'));

        $this->expectException(\RuntimeException::class);

        try {
            $this->service->create($this->dto(), $this->upload($this->pngBytes()));
        } finally {
            self::assertSame([], $this->storedFiles());
        }
    }

    public function testInvalidFileIsRejectedBeforeAnythingIsPersisted(): void
    {
        $this->em->expects(self::never())->method('persist');
        $this->em->expects(self::never())->method('flush');

        try {
            $this->service->create($this->dto(), $this->upload('<svg xmlns="http://www.w3.org/2000/svg"/>'));
            self::fail('An exception was expected.');
        } catch (\Throwable) {
            self::assertSame([], $this->storedFiles());
        }
    }

    private function existingPicture(): Picture
    {
        $storage = new PictureFileStorage(new Filesystem(), $this->uploadDirectory());
        $path = $storage->store($this->upload($this->pngBytes()), 3, 'png');

        return (new Picture())->setSlug('original')->setPath($path)->setLabel('old.png');
    }

    public function testUpdateReplacesFileAfterFlushAndKeepsSlug(): void
    {
        $picture = $this->existingPicture();
        $oldPath = $picture->getPath();
        $this->em->expects(self::once())->method('flush');

        $updated = $this->service->update($picture, $this->dto('hacked-slug'), $this->upload($this->pngBytes()));

        self::assertSame('original', $updated->getSlug());
        self::assertNotSame($oldPath, $updated->getPath());
        self::assertFileDoesNotExist($this->uploadDirectory() . '/' . $oldPath);
        self::assertFileExists($this->uploadDirectory() . '/' . $updated->getPath());
    }

    public function testUpdateKeepsOldFileWhenFlushFails(): void
    {
        $picture = $this->existingPicture();
        $oldPath = $picture->getPath();
        $this->em->method('flush')->willThrowException($this->uniqueViolation());

        try {
            $this->service->update($picture, $this->dto(), $this->upload($this->pngBytes()));
            self::fail('A conflict was expected.');
        } catch (ConflictHttpException) {
            self::assertSame([$this->uploadDirectory() . '/' . $oldPath], $this->storedFiles());
        }
    }

    public function testUpdateWithoutFileKeepsExistingFile(): void
    {
        $picture = $this->existingPicture();
        $oldPath = $picture->getPath();

        $this->service->update($picture, $this->dto(), null);

        self::assertSame($oldPath, $picture->getPath());
        self::assertFileExists($this->uploadDirectory() . '/' . $oldPath);
    }

    public function testDeleteRemovesFileAfterFlush(): void
    {
        $picture = $this->existingPicture();
        $path = $picture->getPath();
        $this->em->expects(self::once())->method('remove');

        $this->service->delete($picture);

        self::assertFileDoesNotExist($this->uploadDirectory() . '/' . $path);
    }
}
