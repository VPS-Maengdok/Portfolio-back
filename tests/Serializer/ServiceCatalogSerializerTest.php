<?php

namespace App\Tests\Serializer;

use App\Entity\Locale;
use App\Entity\ServiceOffer;
use App\Entity\ServiceOfferI18n;
use App\Entity\ServiceOption;
use App\Entity\ServiceOptionI18n;
use App\Enum\ServiceOptionKind;
use App\Serializer\ServiceOfferSerializer;
use App\Serializer\ServiceOptionSerializer;
use PHPUnit\Framework\TestCase;

final class ServiceCatalogSerializerTest extends TestCase
{
    private function locale(int $id): Locale
    {
        $locale = new Locale();
        $property = new \ReflectionProperty(Locale::class, 'id');
        $property->setValue($locale, $id);

        return $locale;
    }

    private function offer(): ServiceOffer
    {
        $offer = (new ServiceOffer())->setPriceFrom(600)->setPeriod('month')->setIsExample(true)->setPosition(3);
        $offer->addI18n((new ServiceOfferI18n())->setLabel('Maintenance')->setItems(['a', 'b'])->setLocale($this->locale(1)));
        $offer->addI18n((new ServiceOfferI18n())->setLabel('Suivi')->setItems(['c'])->setLocale($this->locale(2)));

        return $offer;
    }

    private function option(): ServiceOption
    {
        $option = (new ServiceOption())
            ->setKind(ServiceOptionKind::Delay)
            ->setCode('fast')
            ->setMultiplier('1.15')
            ->setWeeksFactor('0.80');
        $option->addI18n((new ServiceOptionI18n())->setLabel('Fast')->setDescription('Priority start')->setLocale($this->locale(1)));
        $option->addI18n((new ServiceOptionI18n())->setLabel('Rapide')->setLocale($this->locale(2)));

        return $option;
    }

    public function testOfferIsSerializedInTheRequestedLanguage(): void
    {
        $data = (new ServiceOfferSerializer())->details($this->offer(), false, 2);

        self::assertSame(600, $data['priceFrom']);
        self::assertSame('month', $data['period']);
        self::assertTrue($data['isExample']);
        self::assertFalse($data['isHighlighted']);
        self::assertSame('Suivi', $data['i18n']['label']);
        self::assertSame(['c'], $data['i18n']['items']);
        self::assertSame(2, $data['i18n']['locale']);
    }

    public function testOfferAdminFormListsEveryTranslation(): void
    {
        $data = (new ServiceOfferSerializer())->create($this->offer());

        self::assertCount(2, $data['i18n']);
        self::assertSame(['a', 'b'], $data['i18n'][0]['items']);
    }

    public function testOptionNumbersAreFloatsAndUnusedFieldsAreNull(): void
    {
        $data = (new ServiceOptionSerializer())->details($this->option(), false, 1);

        self::assertSame('delay', $data['kind']);
        self::assertSame(1.15, $data['multiplier']);
        self::assertSame(0.8, $data['weeksFactor']);
        self::assertNull($data['price']);
        self::assertNull($data['weeks']);
        self::assertSame('Priority start', $data['i18n']['description']);
    }

    public function testOptionAdminFormListsEveryTranslation(): void
    {
        $data = (new ServiceOptionSerializer())->update($this->option());

        self::assertCount(2, $data['i18n']);
        self::assertNull($data['i18n'][1]['description']);
    }

    public function testMissingTranslationGivesAnEmptyArray(): void
    {
        $data = (new ServiceOfferSerializer())->details(new ServiceOffer(), false, 1);

        self::assertSame([], $data['i18n']);
    }
}
