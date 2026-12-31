<?php

namespace App\Tests\Service;

use App\Service\Shared\ImageUploadValidator;
use App\Service\Shared\ImageWebpConverter;
use App\Tests\Support\TemporaryFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class ImageWebpConverterTest extends TestCase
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

    private function encode(string $format, int $width, int $height, int $shade = 40): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, $shade, 120, 200));

        ob_start();
        match ($format) {
            'png' => imagepng($image),
            'jpeg' => imagejpeg($image),
            'webp' => imagewebp($image, null, 90),
        };

        return (string) ob_get_clean();
    }

    private function convert(string $bytes): array
    {
        $file = $this->upload($bytes);

        return (new ImageWebpConverter())->convert($file, (new ImageUploadValidator())->validate($file));
    }

    public static function formats(): iterable
    {
        yield 'png' => ['png'];
        yield 'jpeg' => ['jpeg'];
        yield 'webp' => ['webp'];
    }

    #[DataProvider('formats')]
    public function testEveryAcceptedFormatBecomesAWebpFile(string $format): void
    {
        $result = $this->convert($this->encode($format, 40, 30));

        self::assertSame('image/webp', $result['mime']);
        self::assertSame('webp', $result['extension']);
        self::assertSame(40, $result['width']);
        self::assertSame(30, $result['height']);

        $content = file_get_contents($result['file']->getPathname());
        self::assertSame('RIFF', substr($content, 0, 4));
        self::assertSame('WEBP', substr($content, 8, 4));
        self::assertSame(strlen($content), $result['size']);
        self::assertSame(hash('sha256', $content), $result['sha256']);
        self::assertSame('image/webp', getimagesize($result['file']->getPathname())['mime']);
    }

    public function testWideImageIsScaledDownKeepingTheRatio(): void
    {
        $result = $this->convert($this->encode('png', 3200, 1800));

        self::assertSame(1600, $result['width']);
        self::assertSame(900, $result['height']);
        $info = getimagesize($result['file']->getPathname());
        self::assertSame(1600, $info[0]);
        self::assertSame(900, $info[1]);
    }

    public function testImageNarrowerThanTheLimitIsNeverEnlarged(): void
    {
        $result = $this->convert($this->encode('jpeg', 800, 2000));

        self::assertSame(800, $result['width']);
        self::assertSame(2000, $result['height']);
    }

    public function testImageExactlyAtTheLimitIsKept(): void
    {
        $result = $this->convert($this->encode('png', 1600, 10));

        self::assertSame(1600, $result['width']);
        self::assertSame(10, $result['height']);
    }

    public function testHashFollowsTheConvertedContent(): void
    {
        $first = $this->convert($this->encode('png', 20, 20, 10));
        $second = $this->convert($this->encode('png', 20, 20, 200));

        self::assertNotSame($first['sha256'], $second['sha256']);
        self::assertSame($first['sha256'], hash_file('sha256', $first['file']->getPathname()));
    }

    public function testTransparencyIsKept(): void
    {
        $image = imagecreatetruecolor(8, 8);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 0, 0, 127));
        ob_start();
        imagepng($image);
        $result = $this->convert((string) ob_get_clean());

        $decoded = imagecreatefromwebp($result['file']->getPathname());
        self::assertGreaterThan(0, (imagecolorat($decoded, 4, 4) >> 24) & 0x7F);
    }

    public function testCorruptedImageDataFailsWithTheStableKey(): void
    {
        $file = $this->upload($this->pngBytes());
        $image = (new ImageUploadValidator())->validate($file);
        $broken = new UploadedFile($this->upload('not an image')->getPathname(), 'x.png', null, null, true);

        try {
            (new ImageWebpConverter())->convert($broken, $image);
            self::fail('A conversion failure was expected.');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertSame(ImageWebpConverter::ERROR_CONVERSION_FAILED, $exception->getMessage());
            self::assertSame(422, $exception->getStatusCode());
        }
    }
}
