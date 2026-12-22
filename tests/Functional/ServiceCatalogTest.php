<?php

namespace App\Tests\Functional;

use App\Entity\ServiceOffer;
use App\Entity\ServiceOfferI18n;
use App\Entity\ServiceOption;
use App\Entity\ServiceOptionI18n;
use App\Enum\ServiceOptionKind;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class ServiceCatalogTest extends DatabaseTestCase
{
    private function offer(string $label, int $position, int $price, string ...$localeCodes): ServiceOffer
    {
        $offer = (new ServiceOffer())->setPriceFrom($price)->setPosition($position)->setIsExample(true);
        $this->em->persist($offer);

        foreach ($localeCodes as $code) {
            $translation = (new ServiceOfferI18n())
                ->setLabel($label . ' ' . $code)
                ->setItems(['First ' . $code, 'Second ' . $code])
                ->setLocale($this->locale($code));
            $offer->addI18n($translation);
            $this->em->persist($translation);
        }

        $this->em->flush();
        $this->em->clear();

        return $offer;
    }

    private function option(ServiceOptionKind $kind, string $code, int $position, string ...$localeCodes): ServiceOption
    {
        $option = (new ServiceOption())->setKind($kind)->setCode($code)->setPosition($position);

        match ($kind) {
            ServiceOptionKind::Type, ServiceOptionKind::Feature => $option->setPrice(900)->setWeeks('1.50'),
            ServiceOptionKind::Complexity => $option->setMultiplier('1.35'),
            ServiceOptionKind::Delay => $option->setMultiplier('1.15')->setWeeksFactor('0.80'),
        };
        $this->em->persist($option);

        foreach ($localeCodes as $localeCode) {
            $translation = (new ServiceOptionI18n())
                ->setLabel($code . ' ' . $localeCode)
                ->setDescription('Description ' . $localeCode)
                ->setLocale($this->locale($localeCode));
            $option->addI18n($translation);
            $this->em->persist($translation);
        }

        $this->em->flush();
        $this->em->clear();

        return $option;
    }

    private function payload(array $override = []): string
    {
        return json_encode(array_merge([
            'kind' => 'feature',
            'code' => 'example-feature',
            'price' => 600,
            'weeks' => 1.5,
            'isExample' => true,
            'position' => 2,
            'i18n' => [
                ['label' => 'Example feature', 'description' => 'Example', 'locale' => $this->locale('en')->getId()],
                ['label' => 'Fonction exemple', 'locale' => $this->locale('fr')->getId()],
            ],
        ], $override), JSON_THROW_ON_ERROR);
    }

    private function send(string $method, string $uri, string $content, array $headers = []): void
    {
        $this->client->request($method, $uri, server: array_merge(['CONTENT_TYPE' => 'application/json'], $headers), content: $content);
    }

    public function testOffersAreListedByPositionInTheRequestedLanguage(): void
    {
        $this->offer('Second', 2, 6000, 'en', 'fr');
        $this->offer('First', 1, 1500, 'en', 'fr');

        $this->client->request('GET', '/service-offer/?locale=fr');

        self::assertResponseStatusCodeSame(200);
        $labels = array_column(array_column($this->json()['data'], 'i18n'), 'label');
        self::assertSame(['First fr', 'Second fr'], $labels);
        self::assertSame(1500, $this->json()['data'][0]['priceFrom']);
        self::assertSame(['First fr', 'Second fr'], $this->json()['data'][0]['i18n']['items']);
    }

    public function testAnOfferWithoutTranslationIsStillListedWithAnEmptyI18n(): void
    {
        $this->offer('Only english', 1, 1500, 'en');

        $this->client->request('GET', '/service-offer/?locale=ko');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->json()['data'][0]['i18n']);
    }

    public function testOfferDetailsAndNotFound(): void
    {
        $offer = $this->offer('Detail', 1, 1500, 'en');

        $this->client->request('GET', '/service-offer/' . $offer->getId() . '?locale=en');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('Detail en', $this->json()['data']['i18n']['label']);

        $this->client->request('GET', '/service-offer/0');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public function testOptionsAreFilteredByKindAndOrdered(): void
    {
        $this->option(ServiceOptionKind::Feature, 'second', 2, 'en');
        $this->option(ServiceOptionKind::Feature, 'first', 1, 'en');
        $this->option(ServiceOptionKind::Delay, 'fast', 1, 'en');

        $this->client->request('GET', '/service-option/?locale=en&kind=feature');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['first', 'second'], array_column($this->json()['data'], 'code'));
        self::assertSame(900, $this->json()['data'][0]['price']);
        self::assertSame(1.5, $this->json()['data'][0]['weeks']);

        $this->client->request('GET', '/service-option/?locale=en');
        self::assertCount(3, $this->json()['data']);
    }

    public function testUnknownKindFilterIsABadRequest(): void
    {
        $this->client->request('GET', '/service-option/?kind=nope');

        self::assertResponseStatusCodeSame(400);
        self::assertSame('error.bad_request', $this->json()['request']['key']);
    }

    public function testFromFormIsReservedToAdministrators(): void
    {
        $option = $this->option(ServiceOptionKind::Complexity, 'standard', 1, 'en', 'fr');
        $uri = '/service-option/' . $option->getId() . '?fromForm=true';

        $this->client->request('GET', $uri);
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', $uri, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken([])]);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', $uri, server: $this->adminHeaders());
        self::assertResponseStatusCodeSame(200);
        self::assertCount(2, $this->json()['data']['i18n']);
    }

    public function testWritesRequireAnAdministrator(): void
    {
        $this->send('POST', '/service-option/', $this->payload());
        self::assertResponseStatusCodeSame(401);

        $this->send('POST', '/service-offer/', '{}', ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken([])]);
        self::assertResponseStatusCodeSame(403);

        $this->send('DELETE', '/service-offer/1', '', ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken([])]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCreatesUpdatesAndDeletesAnOption(): void
    {
        $headers = $this->adminHeaders();

        $this->send('POST', '/service-option/', $this->payload(), $headers);
        self::assertResponseStatusCodeSame(200);
        $created = $this->json()['data'];
        self::assertSame('feature', $created['kind']);
        self::assertSame(600, $created['price']);
        self::assertSame(1.5, $created['weeks']);
        self::assertCount(2, $created['i18n']);

        $update = json_decode($this->payload(['price' => 700, 'i18n' => [
            ['id' => $created['i18n'][0]['id'], 'label' => 'Renamed', 'locale' => $this->locale('en')->getId()],
        ]]), true);
        $this->send('PUT', '/service-option/' . $created['id'], json_encode($update), $headers);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(700, $this->json()['data']['price']);
        self::assertCount(1, $this->json()['data']['i18n']);
        self::assertSame('Renamed', $this->json()['data']['i18n'][0]['label']);

        $this->send('DELETE', '/service-option/' . $created['id'], '', $headers);
        self::assertResponseStatusCodeSame(200);

        $this->client->request('GET', '/service-option/' . $created['id']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testDuplicateCodeOfTheSameKindIsAConflict(): void
    {
        $headers = $this->adminHeaders();
        $this->send('POST', '/service-option/', $this->payload(), $headers);
        self::assertResponseStatusCodeSame(200);

        $this->send('POST', '/service-option/', $this->payload(), $headers);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('service_option.duplicate_code', $this->json()['request']['key']);

        $this->send('POST', '/service-option/', $this->payload(['kind' => 'type']), $headers);
        self::assertResponseStatusCodeSame(200);
    }

    public function testInvalidOptionPayloadReportsTheKeysOfTheViolations(): void
    {
        $this->send('POST', '/service-option/', $this->payload(['kind' => 'complexity', 'price' => null, 'weeks' => null]), $this->adminHeaders());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
        $keys = array_column($this->json()['data']['violations'], 'key');
        self::assertContains('service_option.field_required', $keys);
    }

    public function testAdminCreatesUpdatesAndDeletesAnOffer(): void
    {
        $headers = $this->adminHeaders();
        $payload = [
            'priceFrom' => 600,
            'period' => 'month',
            'isHighlighted' => true,
            'isExample' => true,
            'position' => 3,
            'i18n' => [['label' => 'Maintenance', 'items' => ['Updates', 'Fixes'], 'locale' => $this->locale('en')->getId()]],
        ];

        $this->send('POST', '/service-offer/', json_encode($payload), $headers);
        self::assertResponseStatusCodeSame(200);
        $created = $this->json()['data'];
        self::assertSame('month', $created['period']);
        self::assertSame(['Updates', 'Fixes'], $created['i18n'][0]['items']);

        $payload['priceFrom'] = 700;
        $payload['i18n'][0]['id'] = $created['i18n'][0]['id'];
        $this->send('PUT', '/service-offer/' . $created['id'], json_encode($payload), $headers);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(700, $this->json()['data']['priceFrom']);

        $this->send('DELETE', '/service-offer/' . $created['id'], '', $headers);
        self::assertResponseStatusCodeSame(200);
        $this->client->request('GET', '/service-offer/' . $created['id']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testInvalidOfferPayloadIsRejected(): void
    {
        $this->send('POST', '/service-offer/', json_encode(['priceFrom' => -5, 'period' => 'year', 'i18n' => []]), $this->adminHeaders());

        self::assertResponseStatusCodeSame(422);
        $keys = array_column($this->json()['data']['violations'], 'key');
        self::assertContains('service_offer.price_from.invalid', $keys);
        self::assertContains('service_offer.period.invalid', $keys);
    }
}
