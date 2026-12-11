<?php

namespace App\Service\Shared;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class PictureFileStorage
{
    public function __construct(
        private readonly Filesystem $filesystem,
        #[Autowire('%app.upload_dir%')]
        private readonly string $uploadDir,
    ) {}

    public function store(UploadedFile $file, int $projectId, string $extension): string
    {
        $relativeDirectory = sprintf('projects/%d', $projectId);
        $directory = $this->uploadDir . '/' . $relativeDirectory;
        $this->filesystem->mkdir($directory);

        $fileName = sprintf('%s.%s', bin2hex(random_bytes(16)), $extension);
        $file->move($directory, $fileName);

        return $relativeDirectory . '/' . $fileName;
    }

    public function delete(?string $relativePath): void
    {
        if ($relativePath === null || $relativePath === '') {
            return;
        }

        $base = realpath($this->uploadDir);
        $target = realpath($this->uploadDir . '/' . $relativePath);

        if ($base === false || $target === false) {
            return;
        }

        if (!str_starts_with($target, $base . DIRECTORY_SEPARATOR) || !is_file($target)) {
            return;
        }

        $this->filesystem->remove($target);
    }
}
