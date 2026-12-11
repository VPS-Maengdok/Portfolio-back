<?php

namespace App\Tests\Config;

use App\Service\Shared\ImageUploadValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UploadLimitsTest extends TestCase
{
    public static function dockerfiles(): iterable
    {
        yield 'dev' => ['docker/Dockerfile'];
        yield 'prod' => ['docker/prod.Dockerfile'];
    }

    private function megabytes(string $content, string $setting): int
    {
        self::assertSame(1, preg_match('/' . $setting . '=(\d+)M/', $content, $matches));

        return (int) $matches[1] * 1024 * 1024;
    }

    #[DataProvider('dockerfiles')]
    public function testPhpLimitsAllowTheApplicationLimit(string $file): void
    {
        $content = file_get_contents(dirname(__DIR__, 2) . '/' . $file);

        self::assertGreaterThanOrEqual(ImageUploadValidator::MAX_BYTES, $this->megabytes($content, 'upload_max_filesize'));
        self::assertGreaterThanOrEqual($this->megabytes($content, 'upload_max_filesize'), $this->megabytes($content, 'post_max_size'));
    }

    public function testUploadsAreServedWithHardeningHeaders(): void
    {
        $caddyfile = file_get_contents(dirname(__DIR__, 2) . '/docker/Caddyfile');

        self::assertStringContainsString('X-Content-Type-Options "nosniff"', $caddyfile);
        self::assertStringContainsString('Content-Security-Policy "sandbox"', $caddyfile);
    }
}
