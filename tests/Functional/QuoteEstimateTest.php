<?php

namespace App\Tests\Functional;

use App\Entity\ServiceOption;
use App\Entity\ServiceOptionI18n;
use App\Enum\ServiceOptionKind;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class QuoteEstimateTest extends DatabaseTestCase
{
    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->suffix = bin2hex(random_bytes(4));
    }

    private function code(string $name): string
    {
        return 'example-' . $name . '-' . $this->suffix;
    }

    private function option(ServiceOptionKind $kind, string $name, bool $active = true): ServiceOption
    {
        $option = (new ServiceOption())->setKind($kind)->setCode($this->code($name))->setIsExample(true)->setIsActive($active);

        match ($kind) {
            ServiceOptionKind::Type => $option->setPrice(3000)->setWeeks('4.00'),
            ServiceOptionKind::Feature => $option->setPrice(600)->setWeeks('1.50'),
            ServiceOptionKind::Complexity => $option->setMultiplier('1.35'),
            ServiceOptionKind::Delay => $option->setMultiplier('1.15')->setWeeksFactor('0.80'),
        };
        $this->em->persist($option);

        foreach (['en', 'fr'] as $localeCode) {
            $translation = (new ServiceOptionI18n())->setLabel($name . ' ' . $localeCode)->setLocale($this->locale($localeCode));
            $option->addI18n($translation);
            $this->em->persist($translation);
        }

        $this->em->flush();

        return $option;
    }

    private function catalog(): void
    {
        $this->option(ServiceOptionKind::Type, 'type');
        $this->option(ServiceOptionKind::Feature, 'feature');
        $this->option(ServiceOptionKind::Complexity, 'complexity');
        $this->option(ServiceOptionKind::Delay, 'delay');
        $this->em->clear();
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'type' => $this->code('type'),
            'features' => [$this->code('feature')],
            'complexity' => $this->code('complexity'),
            'delay' => $this->code('delay'),
        ], $override);
    }

    private function post(array|string $content, string $uri = '/quotes/estimate'): void
    {
        $body = is_array($content) ? json_encode($content, JSON_THROW_ON_ERROR) : $content;
        $this->client->request('POST', $uri, server: ['CONTENT_TYPE' => 'application/json'], content: $body);
    }

    public function testAnonymousVisitorGetsTheServerSideEstimate(): void
    {
        $this->catalog();

        $this->post($this->payload());

        self::assertResponseStatusCodeSame(200);
        $json = $this->json();
        self::assertSame('success', $json['request']['result']);
        self::assertSame(200, $json['request']['code']);
        self::assertSame('EUR', $json['data']['currency']);
        self::assertSame(505000, $json['data']['low']);
        self::assertSame(670000, $json['data']['high']);
        self::assertSame(4, $json['data']['weeksMin']);
        self::assertSame(6, $json['data']['weeksMax']);
        self::assertSame(['type', 'feature', 'complexity', 'delay'], array_column($json['data']['lines'], 'kind'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $json['data']['catalogHash']);
        self::assertSame(300000, $json['data']['lines'][0]['price']);
        self::assertSame('type en', $json['data']['lines'][0]['label']);
        self::assertNull($json['data']['lines'][0]['multiplierHundredths']);
        self::assertSame(135, $json['data']['lines'][2]['multiplierHundredths']);
        self::assertSame(115, $json['data']['lines'][3]['multiplierHundredths']);
    }

    public function testLabelsFollowTheLocaleQueryParameter(): void
    {
        $this->catalog();

        $this->post($this->payload(), '/quotes/estimate?locale=fr');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('type fr', $this->json()['data']['lines'][0]['label']);
    }

    public function testEstimateIsIdenticalWhateverTheOrderOfTheFeatures(): void
    {
        $this->catalog();
        $this->option(ServiceOptionKind::Feature, 'second');
        $this->em->clear();

        $this->post($this->payload(['features' => [$this->code('feature'), $this->code('second')]]));
        $first = $this->json()['data'];
        $this->post($this->payload(['features' => [$this->code('second'), $this->code('feature')]]));

        self::assertSame($first['low'], $this->json()['data']['low']);
        self::assertSame($first['high'], $this->json()['data']['high']);
    }

    private function snapshot(): array
    {
        $connection = $this->em->getConnection();
        $tables = $connection->fetchFirstColumn("SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() AND table_type = 'BASE TABLE' ORDER BY table_name");
        $snapshot = [];

        foreach ($tables as $table) {
            $snapshot[$table] = $connection->fetchOne(sprintf("SELECT COUNT(*) || ':' || COALESCE(md5(string_agg(t::text, ',' ORDER BY t::text)), '') FROM \"%s\" t", $table));
        }

        return $snapshot;
    }

    public function testEstimateWritesNothing(): void
    {
        $this->catalog();
        $before = $this->snapshot();

        self::assertArrayHasKey('service_option', $before);
        self::assertArrayHasKey('service_offer', $before);

        $this->post($this->payload());

        self::assertResponseStatusCodeSame(200);
        self::assertSame($before, $this->snapshot());
    }

    public function testRejectedEstimateWritesNothing(): void
    {
        $this->catalog();
        $before = $this->snapshot();

        $this->post($this->payload(['type' => $this->code('missing')]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame($before, $this->snapshot());
    }

    public function testUnknownFieldsAreRejected(): void
    {
        $this->catalog();

        $this->post($this->payload(['price' => 1, 'extra' => true]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
        $violations = $this->json()['data']['violations'];
        self::assertEqualsCanonicalizing(['price', 'extra'], array_column($violations, 'path'));
        self::assertSame(['quote.fields.unknown', 'quote.fields.unknown'], array_column($violations, 'key'));
    }

    public function testInactiveOptionIsUnavailable(): void
    {
        $this->catalog();
        $this->option(ServiceOptionKind::Feature, 'retired', false);
        $this->em->clear();

        $this->post($this->payload(['features' => [$this->code('retired')]]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('quote.option_unavailable', $this->json()['request']['key']);
    }

    public function testUnknownOptionIsUnavailable(): void
    {
        $this->catalog();

        $this->post($this->payload(['type' => $this->code('missing')]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('quote.option_unavailable', $this->json()['request']['key']);
    }

    public function testCodeOfAnotherKindIsUnavailable(): void
    {
        $this->catalog();

        $this->post($this->payload(['type' => $this->code('feature')]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('quote.option_unavailable', $this->json()['request']['key']);
    }

    public function testMissingFieldIsAValidationError(): void
    {
        $this->catalog();
        $content = $this->payload();
        unset($content['delay']);

        $this->post($content);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
        self::assertContains('delay', array_column($this->json()['data']['violations'], 'path'));
    }

    public function testDuplicatedFeaturesAreAValidationError(): void
    {
        $this->catalog();

        $this->post($this->payload(['features' => [$this->code('feature'), $this->code('feature')]]));

        self::assertResponseStatusCodeSame(422);
        self::assertContains('quote.features.duplicate', array_column($this->json()['data']['violations'], 'key'));
    }

    public function testWrongTypesAreAValidationError(): void
    {
        $this->catalog();

        $this->post($this->payload(['features' => 'example']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
    }

    public function testMalformedJsonIsABadRequest(): void
    {
        $this->post('{not json');

        self::assertResponseStatusCodeSame(400);
        self::assertSame('error.bad_request', $this->json()['request']['key']);
    }

    public function testOtherMethodsAreRejected(): void
    {
        $this->client->request('GET', '/quotes/estimate');

        self::assertResponseStatusCodeSame(405);
        self::assertSame('error.method_not_allowed', $this->json()['request']['key']);
    }
}
