<?php

namespace App\Tests\Service;

use App\Service\Shared\ImageUploadValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class ImageUploadValidatorTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    private function upload(string $content, string $clientName = 'photo.png', string $clientType = 'image/png'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return new UploadedFile($path, $clientName, $clientType, null, true);
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    }

    public function testAcceptsRealPngAndReportsItsOwnData(): void
    {
        $result = (new ImageUploadValidator())->validate($this->upload($this->png(), 'whatever.exe', 'text/plain'));

        self::assertSame('png', $result['extension']);
        self::assertSame(1, $result['width']);
        self::assertSame(1, $result['height']);
    }

    public static function rejected(): iterable
    {
        yield 'svg with script' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', ImageUploadValidator::ERROR_UNSUPPORTED_TYPE];
        yield 'php disguised as png' => ['<?php system($_GET["c"]);', ImageUploadValidator::ERROR_UNSUPPORTED_TYPE];
        yield 'corrupted png' => ["\x89PNG\r\n\x1a\ngarbage", ImageUploadValidator::ERROR_UNSUPPORTED_TYPE];
        yield 'too big' => [str_repeat("\0", ImageUploadValidator::MAX_BYTES + 1), ImageUploadValidator::ERROR_INVALID_SIZE];
        yield 'empty' => ['', ImageUploadValidator::ERROR_INVALID_SIZE];
    }

    #[DataProvider('rejected')]
    public function testRejectsUnsafeFiles(string $content, string $errorKey): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage($errorKey);

        (new ImageUploadValidator())->validate($this->upload($content));
    }
}
