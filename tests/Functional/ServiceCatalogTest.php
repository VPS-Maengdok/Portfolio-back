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
    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->suffix = bin2hex(random_bytes(4));
    }

    private function offer(string $label, int $position, int $price, bool $active, string ...$localeCodes): ServiceOffer
    {
        $offer = (new ServiceOffer())->setPriceFrom($price)->setPosition($position)->setIsExample(true)->setIsActive($active);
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

    private function option(ServiceOptionKind $kind, string $code, int $position, bool $active, string ...$localeCodes): ServiceOption
    {
        $option = (new ServiceOption())->setKind($kind)->setCode($code . '-' . $this->suffix)->setPosition($position)->setIsActive($active);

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

    private function ours(array $entries, array $ids): array
    {
        return array_values(array_filter($entries, fn (array $entry) => in_array($entry['id'], $ids, true)));
    }

    private function optionPayload(array $override = []): array
    {
        return array_merge([
            'kind' => 'feature',
            'code' => 'example-' . $this->suffix,
            'price' => 600,
            'weeks' => 1.5,
            'isExample' => true,
            'position' => 2,
            'i18n' => [
                ['label' => 'Example feature', 'description' => 'Example', 'locale' => $this->locale('en')->getId()],
                ['label' => 'Fonction exemple', 'locale' => $this->locale('fr')->getId()],
            ],
        ], $override);
    }

    private function offerPayload(array $override = []): array
    {
        return array_merge([
            'priceFrom' => 600,
            'period' => 'month',
            'isHighlighted' => true,
            'isExample' => true,
            'position' => 3,
            'i18n' => [['label' => 'Maintenance', 'items' => ['Updates', 'Fixes'], 'locale' => $this->locale('en')->getId()]],
        ], $override);
    }

    private function send(string $method, string $uri, array|string $content, array $headers = []): void
    {
        $body = is_array($content) ? json_encode($content, JSON_THROW_ON_ERROR) : $content;
        $this->client->request($method, $uri, server: array_merge(['CONTENT_TYPE' => 'application/json'], $headers), content: $body);
    }

    private function createOption(array $headers, array $override = []): array
    {
        $this->send('POST', '/service-option/', $this->optionPayload($override), $headers);
        self::assertResponseStatusCodeSame(200);

        return $this->json()['data'];
    }

    private function keepTranslations(array $created, array $override = []): array
    {
        $translations = array_map(
            fn (array $i18n) => ['id' => $i18n['id'], 'label' => $i18n['label'], 'locale' => $i18n['locale']],
            $created['i18n']
        );

        return $this->optionPayload(array_merge(['i18n' => $translations], $override));
    }

    private function violationKeys(): array
    {
        return array_column($this->json()['data']['violations'], 'key');
    }

    public function testOffersAreListedByPositionInTheRequestedLanguage(): void
    {
        $second = $this->offer('Second', 902, 6000, true, 'en', 'fr');
        $first = $this->offer('First', 901, 1500, true, 'en', 'fr');

        $this->client->request('GET', '/service-offer/?locale=fr');

        self::assertResponseStatusCodeSame(200);
        $ours = $this->ours($this->json()['data'], [$first->getId(), $second->getId()]);
        self::assertSame(['First fr', 'Second fr'], array_column(array_column($ours, 'i18n'), 'label'));
        self::assertSame(1500, $ours[0]['priceFrom']);
        self::assertTrue($ours[0]['isActive']);
        self::assertSame(['First fr', 'Second fr'], $ours[0]['i18n']['items']);
    }

    public function testAnOfferWithoutTranslationIsStillListedWithAnEmptyI18n(): void
    {
        $offer = $this->offer('Only english', 901, 1500, true, 'en');

        $this->client->request('GET', '/service-offer/?locale=ko');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->ours($this->json()['data'], [$offer->getId()])[0]['i18n']);
    }

    public function testOfferDetailsAndNotFound(): void
    {
        $offer = $this->offer('Detail', 901, 1500, true, 'en');

        $this->client->request('GET', '/service-offer/' . $offer->getId() . '?locale=en');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('Detail en', $this->json()['data']['i18n']['label']);

        $this->client->request('GET', '/service-offer/0');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public function testOptionsAreFilteredByKindAndOrdered(): void
    {
        $second = $this->option(ServiceOptionKind::Feature, 'second', 2, true, 'en');
        $first = $this->option(ServiceOptionKind::Feature, 'first', 1, true, 'en');
        $delay = $this->option(ServiceOptionKind::Delay, 'fast', 1, true, 'en');
        $ids = [$first->getId(), $second->getId(), $delay->getId()];

        $this->client->request('GET', '/service-option/?locale=en&kind=feature');

        self::assertResponseStatusCodeSame(200);
        $features = $this->ours($this->json()['data'], $ids);
        self::assertSame(['first-' . $this->suffix, 'second-' . $this->suffix], array_column($features, 'code'));
        self::assertSame(900, $features[0]['price']);
        self::assertSame(1.5, $features[0]['weeks']);
        self::assertSame([], array_filter($this->json()['data'], fn (array $entry) => $entry['kind'] !== 'feature'));

        $this->client->request('GET', '/service-option/?locale=en');
        self::assertCount(3, $this->ours($this->json()['data'], $ids));
    }

    public function testUnknownKindFilterIsABadRequest(): void
    {
        $this->client->request('GET', '/service-option/?kind=nope');

        self::assertResponseStatusCodeSame(400);
        self::assertSame('error.bad_request', $this->json()['request']['key']);
    }

    public function testFromFormIsReservedToAdministrators(): void
    {
        $option = $this->option(ServiceOptionKind::Complexity, 'standard', 1, true, 'en', 'fr');
        $uri = '/service-option/' . $option->getId() . '?fromForm=true';

        $this->client->request('GET', $uri);
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', $uri, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken([])]);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', $uri, server: $this->adminHeaders());
        self::assertResponseStatusCodeSame(200);
        self::assertCount(2, $this->json()['data']['i18n']);
    }

    public function testFromFormOnTheListsIsReservedToAdministrators(): void
    {
        foreach (['/service-offer/?fromForm=true', '/service-option/?fromForm=true'] as $uri) {
            $this->client->request('GET', $uri);
            self::assertResponseStatusCodeSame(401);
            self::assertSame('error.unauthorized', $this->json()['request']['key']);

            $this->client->request('GET', $uri, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken([])]);
            self::assertResponseStatusCodeSame(403);
            self::assertSame('error.forbidden', $this->json()['request']['key']);

            $this->client->request('GET', $uri, server: $this->adminHeaders());
            self::assertResponseStatusCodeSame(200);
        }
    }

    public function testWritesRequireAnAdministrator(): void
    {
        $this->send('POST', '/service-option/', $this->optionPayload());
        self::assertResponseStatusCodeSame(401);

        $this->send('POST', '/service-offer/', '{}', ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken([])]);
        self::assertResponseStatusCodeSame(403);

        $this->send('DELETE', '/service-offer/1', '', ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken([])]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCreatesUpdatesAndDeletesAnOption(): void
    {
        $headers = $this->adminHeaders();
        $created = $this->createOption($headers);

        self::assertSame('feature', $created['kind']);
        self::assertSame(600, $created['price']);
        self::assertSame(1.5, $created['weeks']);
        self::assertTrue($created['isActive']);
        self::assertCount(2, $created['i18n']);

        $update = $this->optionPayload(['price' => 700, 'i18n' => [
            ['id' => $created['i18n'][0]['id'], 'label' => 'Renamed', 'locale' => $this->locale('en')->getId()],
        ]]);
        $this->send('PUT', '/service-option/' . $created['id'], $update, $headers);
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
        $this->createOption($headers);

        $this->send('POST', '/service-option/', $this->optionPayload(), $headers);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('service_option.duplicate_code', $this->json()['request']['key']);

        $this->send('POST', '/service-option/', $this->optionPayload(['kind' => 'type']), $headers);
        self::assertResponseStatusCodeSame(200);
    }

    public function testUpdateWithTheCodeOfAnotherOptionIsAConflictButOwnCodeIsAccepted(): void
    {
        $headers = $this->adminHeaders();
        $first = $this->createOption($headers, ['code' => 'first-' . $this->suffix]);
        $second = $this->createOption($headers, ['code' => 'second-' . $this->suffix]);

        $this->send('PUT', '/service-option/' . $second['id'], $this->keepTranslations($second, ['code' => $first['code']]), $headers);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('service_option.duplicate_code', $this->json()['request']['key']);

        $this->send('PUT', '/service-option/' . $second['id'], $this->keepTranslations($second, ['code' => $second['code'], 'price' => 650]), $headers);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(650, $this->json()['data']['price']);
    }

    public function testAFieldNotUsedByTheKindIsRejectedOverHttp(): void
    {
        $this->send('POST', '/service-option/', $this->optionPayload(['kind' => 'complexity', 'multiplier' => 1.1, 'price' => 100, 'weeks' => null]), $this->adminHeaders());

        self::assertResponseStatusCodeSame(422);
        self::assertContains('service_option.field_not_allowed', $this->violationKeys());
    }

    public function testAMissingFieldForTheKindIsRejectedOverHttp(): void
    {
        $this->send('POST', '/service-option/', $this->optionPayload(['kind' => 'complexity', 'price' => null, 'weeks' => null]), $this->adminHeaders());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
        self::assertContains('service_option.field_required', $this->violationKeys());
    }

    public function testUnknownKindInTheBodyIsAValidationError(): void
    {
        $headers = $this->adminHeaders();

        $this->send('POST', '/service-option/', $this->optionPayload(['kind' => 'nope']), $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertContains('service_option.kind.invalid', $this->violationKeys());

        $created = $this->createOption($headers);
        $this->send('PUT', '/service-option/' . $created['id'], $this->optionPayload(['kind' => 'nope']), $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertContains('service_option.kind.invalid', $this->violationKeys());
    }

    public function testTheSameLocaleTwiceInTheBodyIsAValidationError(): void
    {
        $headers = $this->adminHeaders();
        $english = $this->locale('en')->getId();
        $duplicated = [
            ['label' => 'One', 'locale' => $english],
            ['label' => 'Two', 'locale' => $english],
        ];

        $this->send('POST', '/service-option/', $this->optionPayload(['i18n' => $duplicated]), $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertContains('i18n.duplicate_locale', $this->violationKeys());

        $this->send('POST', '/service-offer/', $this->offerPayload(['i18n' => $duplicated]), $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertContains('i18n.duplicate_locale', $this->violationKeys());

        $created = $this->createOption($headers);
        $this->send('PUT', '/service-option/' . $created['id'], $this->optionPayload(['i18n' => $duplicated]), $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertContains('i18n.duplicate_locale', $this->violationKeys());
    }

    public function testAdminCreatesUpdatesAndDeletesAnOffer(): void
    {
        $headers = $this->adminHeaders();
        $payload = $this->offerPayload();

        $this->send('POST', '/service-offer/', $payload, $headers);
        self::assertResponseStatusCodeSame(200);
        $created = $this->json()['data'];
        self::assertSame('month', $created['period']);
        self::assertSame(['Updates', 'Fixes'], $created['i18n'][0]['items']);

        $payload['priceFrom'] = 700;
        $payload['i18n'][0]['id'] = $created['i18n'][0]['id'];
        $this->send('PUT', '/service-offer/' . $created['id'], $payload, $headers);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(700, $this->json()['data']['priceFrom']);

        $this->send('DELETE', '/service-offer/' . $created['id'], '', $headers);
        self::assertResponseStatusCodeSame(200);
        $this->client->request('GET', '/service-offer/' . $created['id']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testInvalidOfferPayloadIsRejected(): void
    {
        $this->send('POST', '/service-offer/', ['priceFrom' => -5, 'period' => 'year', 'i18n' => []], $this->adminHeaders());

        self::assertResponseStatusCodeSame(422);
        self::assertContains('service_offer.price_from.invalid', $this->violationKeys());
        self::assertContains('service_offer.period.invalid', $this->violationKeys());
    }

    public function testInactiveOffersAreHiddenFromThePublic(): void
    {
        $active = $this->offer('Active', 901, 1500, true, 'en');
        $inactive = $this->offer('Inactive', 902, 1500, false, 'en');
        $ids = [$active->getId(), $inactive->getId()];

        $this->client->request('GET', '/service-offer/?locale=en');
        self::assertSame([$active->getId()], array_column($this->ours($this->json()['data'], $ids), 'id'));

        $this->client->request('GET', '/service-offer/' . $inactive->getId() . '?locale=en');
        self::assertResponseStatusCodeSame(404);

        $headers = $this->adminHeaders();
        $this->client->request('GET', '/service-offer/?locale=en', server: $headers);
        $listed = $this->ours($this->json()['data'], $ids);
        self::assertSame([$active->getId(), $inactive->getId()], array_column($listed, 'id'));
        self::assertFalse($listed[1]['isActive']);

        $this->client->request('GET', '/service-offer/' . $inactive->getId() . '?locale=en', server: $headers);
        self::assertResponseStatusCodeSame(200);

        $this->client->request('GET', '/service-offer/' . $inactive->getId() . '?fromForm=true', server: $headers);
        self::assertResponseStatusCodeSame(200);
        self::assertFalse($this->json()['data']['isActive']);
    }

    public function testInactiveOptionsAreHiddenFromThePublicAndAdminCanToggleThem(): void
    {
        $active = $this->option(ServiceOptionKind::Feature, 'active', 1, true, 'en');
        $inactive = $this->option(ServiceOptionKind::Feature, 'inactive', 2, false, 'en');
        $ids = [$active->getId(), $inactive->getId()];

        $this->client->request('GET', '/service-option/?locale=en&kind=feature');
        self::assertSame([$active->getId()], array_column($this->ours($this->json()['data'], $ids), 'id'));

        $this->client->request('GET', '/service-option/' . $inactive->getId() . '?locale=en');
        self::assertResponseStatusCodeSame(404);

        $headers = $this->adminHeaders();
        $this->client->request('GET', '/service-option/?locale=en&kind=feature', server: $headers);
        self::assertSame($ids, array_column($this->ours($this->json()['data'], $ids), 'id'));

        $this->client->request('GET', '/service-option/' . $inactive->getId() . '?locale=en', server: $headers);
        self::assertResponseStatusCodeSame(200);

        $this->client->request('GET', '/service-option/' . $inactive->getId() . '?fromForm=true', server: $headers);
        $form = $this->json()['data'];
        $this->send('PUT', '/service-option/' . $inactive->getId(), $this->keepTranslations($form, ['code' => $inactive->getCode(), 'isActive' => true]), $headers);
        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->json()['data']['isActive']);

        $this->client->request('GET', '/service-option/' . $inactive->getId() . '?locale=en');
        self::assertResponseStatusCodeSame(200);
    }
}
