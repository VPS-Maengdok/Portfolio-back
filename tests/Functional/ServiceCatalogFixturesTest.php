<?php

namespace App\Tests\Functional;

use App\DataFixtures\ServiceCatalogData;
use App\DataFixtures\ServiceCatalogFixtures;
use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class ServiceCatalogFixturesTest extends DatabaseTestCase
{
    private function load(): void
    {
        (new ORMExecutor($this->em))->execute([new ServiceCatalogFixtures()], true);
        $this->em->clear();
    }

    private function get(string $uri): array
    {
        $this->client->request('GET', $uri);
        self::assertResponseStatusCodeSame(200);

        return $this->json()['data'];
    }

    public function testLoadingTwiceDoesNotDuplicateAnything(): void
    {
        $this->load();
        $connection = $this->em->getConnection();
        $counts = [
            (int) $connection->fetchOne('SELECT COUNT(*) FROM service_offer'),
            (int) $connection->fetchOne('SELECT COUNT(*) FROM service_offer_i18n'),
            (int) $connection->fetchOne('SELECT COUNT(*) FROM service_option'),
            (int) $connection->fetchOne('SELECT COUNT(*) FROM service_option_i18n'),
        ];

        $this->load();

        self::assertSame($counts, [
            (int) $connection->fetchOne('SELECT COUNT(*) FROM service_offer'),
            (int) $connection->fetchOne('SELECT COUNT(*) FROM service_offer_i18n'),
            (int) $connection->fetchOne('SELECT COUNT(*) FROM service_option'),
            (int) $connection->fetchOne('SELECT COUNT(*) FROM service_option_i18n'),
        ]);
        self::assertSame(count(ServiceCatalogData::offers()) * 3, $counts[1]);
        self::assertSame(count(ServiceCatalogData::options()) * 3, $counts[3]);
    }

    public function testTheOffersAreServedInEveryLanguage(): void
    {
        $this->load();
        $expected = ServiceCatalogData::offers();

        foreach (['fr', 'en', 'ko'] as $locale) {
            $offers = $this->get('/service-offer/?locale=' . $locale);

            self::assertCount(count($expected), $offers);
            foreach ($expected as $index => $offer) {
                self::assertSame($offer['label'][$locale], $offers[$index]['i18n']['label']);
                self::assertSame(array_column($offer['items'], $locale), $offers[$index]['i18n']['items']);
                self::assertSame($offer['priceFrom'], $offers[$index]['priceFrom']);
                self::assertSame($offer['period'], $offers[$index]['period']);
                self::assertSame($offer['isHighlighted'], $offers[$index]['isHighlighted']);
                self::assertTrue($offers[$index]['isExample']);
            }
        }
    }

    public function testTheOptionsAreServedInEveryLanguage(): void
    {
        $this->load();

        foreach (['fr', 'en', 'ko'] as $locale) {
            $options = $this->get('/service-option/?locale=' . $locale);
            $byKey = [];
            foreach ($options as $option) {
                $byKey[$option['kind'] . ':' . $option['code']] = $option;
            }

            foreach (ServiceCatalogData::options() as $expected) {
                $served = $byKey[$expected['kind'] . ':' . $expected['code']];

                self::assertSame($expected['label'][$locale], $served['i18n']['label']);
                self::assertSame($expected['help'][$locale] ?? null, $served['i18n']['description'] ?? null);
                self::assertSame($expected['price'] ?? null, $served['price']);
                self::assertTrue($served['isExample']);
            }
        }
    }

    public function testTheEstimateMatchesTheHandComputedFormulaOfTheMockup(): void
    {
        $this->load();

        $this->client->request('POST', '/quotes/estimate', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'type' => 'example-webapp',
            'features' => ['example-auth', 'example-payment'],
            'complexity' => 'example-ambitious',
            'delay' => 'example-fast',
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];

        self::assertSame(1130000, $data['low']);
        self::assertSame(1510000, $data['high']);
        self::assertSame(9, $data['weeksMin']);
        self::assertSame(13, $data['weeksMax']);
    }
}
