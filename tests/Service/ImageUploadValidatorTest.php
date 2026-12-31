<?php

namespace App\Tests\Service;

use App\Service\Shared\ImageUploadValidator;
use App\Tests\Support\TemporaryFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class ImageUploadValidatorTest extends TestCase
{
    use TemporaryFiles;

    protected function setUp(): void
    {
        $this->setUpWorkDirectory();
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkDirectory();
    }

    public function testAcceptsRealPngAndReportsItsOwnData(): void
    {
        $result = (new ImageUploadValidator())->validate($this->upload($this->pngBytes(), 'whatever.exe'));

        self::assertSame('image/png', $result['mime']);
        self::assertSame('png', $result['extension']);
        self::assertSame(1, $result['width']);
        self::assertSame(1, $result['height']);
    }

    public function testAcceptsJpegWithItsRealMime(): void
    {
        $image = imagecreatetruecolor(4, 3);
        ob_start();
        imagejpeg($image);
        $bytes = ob_get_clean();

        $result = (new ImageUploadValidator())->validate($this->upload($bytes, 'photo.png'));

        self::assertSame('image/jpeg', $result['mime']);
        self::assertSame('jpg', $result['extension']);
    }

    public static function rejected(): iterable
    {
        yield 'svg with script' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', ImageUploadValidator::ERROR_UNSUPPORTED_TYPE];
        yield 'php disguised as png' => ['<?php system($_GET["c"]);', ImageUploadValidator::ERROR_UNSUPPORTED_TYPE];
        yield 'garbage after png signature' => ["\x89PNG\r\n\x1a\ngarbage", ImageUploadValidator::ERROR_UNSUPPORTED_TYPE];
        yield 'too big' => [str_repeat("\0", ImageUploadValidator::MAX_BYTES + 1), ImageUploadValidator::ERROR_INVALID_SIZE];
        yield 'empty' => ['', ImageUploadValidator::ERROR_INVALID_SIZE];
        yield 'png header without image data' => ["\x89PNG\r\n\x1a\n\x00\x00\x00\x0dIHDR" . str_repeat("\0", 13), ImageUploadValidator::ERROR_INVALID_IMAGE];
    }

    #[DataProvider('rejected')]
    public function testRejectsUnsafeFiles(string $content, string $errorKey): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage($errorKey);

        (new ImageUploadValidator())->validate($this->upload($content));
    }

    public function testRejectsImagesLargerThanTheDimensionLimit(): void
    {
        $image = imagecreatetruecolor(ImageUploadValidator::MAX_DIMENSION + 1, 1);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage(ImageUploadValidator::ERROR_INVALID_DIMENSIONS);

        (new ImageUploadValidator())->validate($this->upload($bytes));
    }

    private function pngHeader(int $width, int $height): string
    {
        $ihdr = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr));
    }

    public function testRejectsImagesAboveThePixelLimitEvenWhenEachSideIsAllowed(): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage(ImageUploadValidator::ERROR_INVALID_DIMENSIONS);

        (new ImageUploadValidator())->validate($this->upload($this->pngHeader(5000, 5000)));
    }

    public function testAcceptsAnImageJustUnderThePixelLimit(): void
    {
        $result = (new ImageUploadValidator())->validate($this->upload($this->pngHeader(4899, 4899)));

        self::assertSame(4899, $result['width']);
        self::assertSame(4899, $result['height']);
    }
}
