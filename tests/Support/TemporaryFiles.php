<?php

namespace App\Tests\Support;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

trait TemporaryFiles
{
    private string $workDirectory;

    protected function setUpWorkDirectory(): void
    {
        $this->workDirectory = sys_get_temp_dir() . '/portfolio-tests-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->workDirectory . '/uploads');
    }

    protected function tearDownWorkDirectory(): void
    {
        (new Filesystem())->remove($this->workDirectory);
    }

    protected function pngBytes(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    }

    protected function upload(string $content, string $clientName = 'photo.png'): UploadedFile
    {
        $path = $this->workDirectory . '/' . bin2hex(random_bytes(6));
        file_put_contents($path, $content);

        return new UploadedFile($path, $clientName, null, null, true);
    }

    protected function uploadDirectory(): string
    {
        return $this->workDirectory . '/uploads';
    }
}
