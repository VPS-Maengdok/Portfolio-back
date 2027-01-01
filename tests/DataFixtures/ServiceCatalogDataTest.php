<?php

namespace App\Tests\DataFixtures;

use App\DataFixtures\ServiceCatalogData;
use App\Enum\ServiceOptionKind;
use PHPUnit\Framework\TestCase;

final class ServiceCatalogDataTest extends TestCase
{
    public function testEveryOfferHasAllLocalesAndNonEmptyTexts(): void
    {
        foreach (ServiceCatalogData::offers() as $offer) {
            foreach (ServiceCatalogData::LOCALES as $locale) {
                self::assertNotSame('', trim($offer['label'][$locale]));
            }

            self::assertNotSame([], $offer['items']);
            self::assertLessThanOrEqual(20, count($offer['items']));

            foreach ($offer['items'] as $item) {
                foreach (ServiceCatalogData::LOCALES as $locale) {
                    self::assertNotSame('', trim($item[$locale]));
                }
            }
        }
    }

    public function testEveryOptionHasAllLocalesAndHelpIsCompleteWhenPresent(): void
    {
        foreach (ServiceCatalogData::options() as $option) {
            foreach (ServiceCatalogData::LOCALES as $locale) {
                self::assertNotSame('', trim($option['label'][$locale]));

                if ($option['help'] !== null) {
                    self::assertNotSame('', trim($option['help'][$locale]));
                }
            }
        }
    }

    public function testKoreanTextsContainHangul(): void
    {
        $texts = [];
        foreach (ServiceCatalogData::offers() as $offer) {
            $texts[] = $offer['label']['ko'];
            foreach ($offer['items'] as $item) {
                $texts[] = $item['ko'];
            }
        }
        foreach (ServiceCatalogData::options() as $option) {
            $texts[] = $option['label']['ko'];
            if ($option['help'] !== null) {
                $texts[] = $option['help']['ko'];
            }
        }

        foreach ($texts as $text) {
            self::assertSame(1, preg_match('/\p{Hangul}/u', $text), $text);
        }
    }

    public function testOptionCodesAreUniquePerKindAndValid(): void
    {
        $seen = [];
        foreach (ServiceCatalogData::options() as $option) {
            self::assertNotNull(ServiceOptionKind::tryFrom($option['kind']));
            self::assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $option['code']);
            self::assertLessThanOrEqual(64, strlen($option['code']));

            $key = $option['kind'] . ':' . $option['code'];
            self::assertArrayNotHasKey($key, $seen);
            $seen[$key] = true;
        }
    }

    public function testEveryKindIsRepresented(): void
    {
        $kinds = array_unique(array_column(ServiceCatalogData::options(), 'kind'));
        sort($kinds);

        self::assertSame(['complexity', 'delay', 'feature', 'type'], $kinds);
    }

    public function testFieldsFollowTheKindAndAreIntegers(): void
    {
        foreach (ServiceCatalogData::options() as $option) {
            $expected = match ($option['kind']) {
                'type', 'feature' => ['price', 'weeksHundredths'],
                'complexity' => ['multiplierHundredths'],
                'delay' => ['multiplierHundredths', 'weeksFactorHundredths'],
            };

            foreach (['price', 'weeksHundredths', 'multiplierHundredths', 'weeksFactorHundredths'] as $field) {
                if (in_array($field, $expected, true)) {
                    self::assertIsInt($option[$field], $option['code'] . ' ' . $field);
                    self::assertGreaterThan(0, $option[$field]);
                } else {
                    self::assertArrayNotHasKey($field, $option);
                }
            }
        }
    }

    public function testMultipliersKeepTheValuesOfTheMockup(): void
    {
        $multipliers = [];
        foreach (ServiceCatalogData::options() as $option) {
            if (isset($option['multiplierHundredths'])) {
                $multipliers[$option['kind'] . ':' . $option['code']] = $option['multiplierHundredths'];
            }
        }

        self::assertSame(90, $multipliers['complexity:example-simple']);
        self::assertSame(100, $multipliers['complexity:example-standard']);
        self::assertSame(135, $multipliers['complexity:example-ambitious']);
        self::assertSame(115, $multipliers['delay:example-fast']);
        self::assertSame(130, $multipliers['delay:example-urgent']);
    }

    public function testExactlyOneOfThreeOffersIsHighlightedAndEverythingIsExample(): void
    {
        $offers = ServiceCatalogData::offers();

        self::assertCount(3, $offers);
        self::assertCount(1, array_filter($offers, static fn (array $offer): bool => $offer['isHighlighted']));

        foreach ([...$offers, ...ServiceCatalogData::options()] as $entry) {
            self::assertTrue($entry['isExample']);
        }
    }

    public function testCodesAreAllPrefixedAndOffersHaveGenericNames(): void
    {
        foreach (ServiceCatalogData::options() as $option) {
            self::assertStringStartsWith('example-', $option['code']);
        }

        self::assertSame(
            ['Example offer A', 'Example offer B', 'Example offer C'],
            array_map(static fn (array $offer): string => $offer['label']['en'], ServiceCatalogData::offers())
        );
        self::assertSame(
            ['Offre d\'exemple A', 'Offre d\'exemple B', 'Offre d\'exemple C'],
            array_map(static fn (array $offer): string => $offer['label']['fr'], ServiceCatalogData::offers())
        );
        self::assertSame(
            [false, true, false],
            array_map(static fn (array $offer): bool => $offer['isHighlighted'], ServiceCatalogData::offers())
        );
    }

    public function testOfferPricesAreIntegersAndPeriodIsMonthOrNull(): void
    {
        foreach (ServiceCatalogData::offers() as $offer) {
            self::assertIsInt($offer['priceFrom']);
            self::assertContains($offer['period'], ['month', null]);
        }
    }

    public function testOfferLabelsInEnglishAreUniqueBecauseTheyAreTheNaturalKey(): void
    {
        $labels = array_map(static fn (array $offer): string => $offer['label']['en'], ServiceCatalogData::offers());

        self::assertSame($labels, array_values(array_unique($labels)));
    }
}
