<?php

namespace App\Tests\Service;

use App\Service\Shared\PictureFileStorage;
use App\Tests\Support\TemporaryFiles;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class PictureFileStorageTest extends TestCase
{
    use TemporaryFiles;

    private PictureFileStorage $storage;

    protected function setUp(): void
    {
        $this->setUpWorkDirectory();
        $this->storage = new PictureFileStorage(new Filesystem(), $this->uploadDirectory());
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkDirectory();
    }

    public function testStoreUsesGeneratedNameInsideProjectDirectory(): void
    {
        $path = $this->storage->store($this->upload($this->pngBytes(), '../../evil.php'), 7, 'png');

        self::assertMatchesRegularExpression('#^projects/7/[a-f0-9]{32}\.png$#', $path);
        self::assertFileExists($this->uploadDirectory() . '/' . $path);
    }

    public function testDeleteRemovesStoredFile(): void
    {
        $path = $this->storage->store($this->upload($this->pngBytes()), 1, 'png');

        $this->storage->delete($path);

        self::assertFileDoesNotExist($this->uploadDirectory() . '/' . $path);
    }

    public function testDeleteNeverTouchesFilesOutsideUploadDirectory(): void
    {
        $outside = $this->workDirectory . '/outside.txt';
        file_put_contents($outside, 'keep');

        $this->storage->delete('../outside.txt');
        $this->storage->delete($outside);
        $this->storage->delete('projects/../../outside.txt');

        self::assertFileExists($outside);
    }

    public function testDeleteIgnoresEmptyAndMissingPaths(): void
    {
        $this->storage->delete(null);
        $this->storage->delete('');
        $this->storage->delete('projects/9/missing.png');

        self::assertDirectoryExists($this->uploadDirectory());
    }

    public function testDeleteDoesNotFollowSymlinkOutsideUploadDirectory(): void
    {
        $outside = $this->workDirectory . '/secret.txt';
        file_put_contents($outside, 'keep');
        symlink($outside, $this->uploadDirectory() . '/link.png');

        $this->storage->delete('link.png');

        self::assertFileExists($outside);
    }
}
