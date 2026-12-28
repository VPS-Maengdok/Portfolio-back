<?php

namespace App\Tests\Serializer;

use App\Entity\Locale;
use App\Entity\Picture;
use App\Entity\PictureI18n;
use App\Serializer\PictureSerializer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PictureSerializerTest extends TestCase
{
    private function locale(int $id): Locale
    {
        $locale = new Locale();
        $property = new \ReflectionProperty(Locale::class, 'id');
        $property->setValue($locale, $id);

        return $locale;
    }

    private function picture(string $path = 'projects/12/abc.webp'): Picture
    {
        $picture = (new Picture())
            ->setLabel('abc.webp')
            ->setSlug('capture')
            ->setPath($path)
            ->setMimeType('image/webp')
            ->setBytesSize(10)
            ->setWidth(1600)
            ->setHeight(1000)
            ->setSha256(str_repeat('a', 64));
        $picture->setCreatedAtValue();

        return $picture;
    }

    private function withAlt(Picture $picture, int $localeId, string $alt): Picture
    {
        $picture->addI18n((new PictureI18n())->setAlt($alt)->setLocale($this->locale($localeId)));

        return $picture;
    }

    public static function bases(): iterable
    {
        yield 'no trailing slash' => ['https://files.example.test/uploads', 'projects/12/abc.webp'];
        yield 'trailing slash' => ['https://files.example.test/uploads/', 'projects/12/abc.webp'];
        yield 'several trailing slashes' => ['https://files.example.test/uploads//', 'projects/12/abc.webp'];
        yield 'leading slash on the path' => ['https://files.example.test/uploads', '/projects/12/abc.webp'];
        yield 'both slashes' => ['https://files.example.test/uploads/', '/projects/12/abc.webp'];
    }

    #[DataProvider('bases')]
    public function testTheUrlJoinsTheBaseAndThePathWithASingleSlash(string $base, string $path): void
    {
        $payload = (new PictureSerializer($base))->details($this->picture($path));

        self::assertSame('https://files.example.test/uploads/projects/12/abc.webp', $payload['url']);
    }

    public function testThePathIsLeftUnchanged(): void
    {
        $payload = (new PictureSerializer('https://files.example.test/uploads/'))->details($this->picture('/projects/12/abc.webp'));

        self::assertSame('/projects/12/abc.webp', $payload['path']);
    }

    public function testTheBaseIsConfigurable(): void
    {
        $other = (new PictureSerializer('http://localhost:8000/uploads'))->details($this->picture());

        self::assertSame('http://localhost:8000/uploads/projects/12/abc.webp', $other['url']);
    }

    public function testTheListCarriesTheUrlOfEveryPicture(): void
    {
        $list = (new PictureSerializer('https://files.example.test/uploads'))->list([$this->picture('projects/1/a.png'), $this->picture('projects/1/b.png')]);

        self::assertSame(
            ['https://files.example.test/uploads/projects/1/a.png', 'https://files.example.test/uploads/projects/1/b.png'],
            array_column($list, 'url'),
        );
    }

    public function testTheAltOfTheReadLocaleIsReturned(): void
    {
        $picture = $this->withAlt($this->withAlt($this->withAlt($this->picture(), 1, 'Capture'), 2, 'Screenshot'), 3, '스크린샷');
        $serializer = new PictureSerializer('https://files.example.test/uploads');

        self::assertSame('Capture', $serializer->details($picture, false, 1)['alt']);
        self::assertSame('Screenshot', $serializer->details($picture, false, 2)['alt']);
        self::assertSame('스크린샷', $serializer->details($picture, false, 3)['alt']);
    }

    public function testTheAltFallsBackToTheFirstTranslationWhenTheLocaleIsMissing(): void
    {
        $picture = $this->withAlt($this->withAlt($this->picture(), 2, 'Screenshot'), 1, 'Capture');
        $serializer = new PictureSerializer('https://files.example.test/uploads');

        self::assertSame('Screenshot', $serializer->details($picture, false, 3)['alt']);
        self::assertSame('Screenshot', $serializer->details($picture)['alt']);
    }

    public function testThePayloadHasANullAltWithoutTranslations(): void
    {
        $payload = (new PictureSerializer('https://files.example.test/uploads'))->details($this->picture(), false, 1);

        self::assertArrayHasKey('alt', $payload);
        self::assertNull($payload['alt']);
    }

    public function testTheAdminFormatListsEveryTranslationInsteadOfTheAlt(): void
    {
        $picture = $this->withAlt($this->withAlt($this->picture(), 1, 'Capture'), 2, 'Screenshot');
        $payload = (new PictureSerializer('https://files.example.test/uploads'))->details($picture, true);

        self::assertArrayNotHasKey('alt', $payload);
        self::assertSame(['Capture', 'Screenshot'], array_column($payload['i18n'], 'alt'));
        self::assertSame([1, 2], array_column($payload['i18n'], 'locale'));
        self::assertSame($payload, (new PictureSerializer('https://files.example.test/uploads'))->create($picture));
    }
}
