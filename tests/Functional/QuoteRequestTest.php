<?php

namespace App\Tests\Functional;

use App\Entity\ServiceOption;
use App\Entity\ServiceOptionI18n;
use App\Enum\ServiceOptionKind;
use App\Message\QuoteNotification;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

#[Group('database')]
final class QuoteRequestTest extends DatabaseTestCase
{
    private const ALLOWED_ORIGIN = 'https://allowed.example.test';
    private const OTHER_ORIGIN = 'https://other.example.test';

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

    private function option(ServiceOptionKind $kind, string $name): void
    {
        $option = (new ServiceOption())->setKind($kind)->setCode($this->code($name))->setIsExample(true);

        match ($kind) {
            ServiceOptionKind::Type => $option->setPrice(3000)->setWeeks('4.00'),
            ServiceOptionKind::Feature => $option->setPrice(600)->setWeeks('1.50'),
            ServiceOptionKind::Complexity => $option->setMultiplier('1.35'),
            ServiceOptionKind::Delay => $option->setMultiplier('1.15')->setWeeksFactor('0.80'),
        };
        $this->em->persist($option);
        $translation = (new ServiceOptionI18n())->setLabel($name . ' en')->setLocale($this->locale('en'));
        $option->addI18n($translation);
        $this->em->persist($translation);
        $this->em->flush();
    }

    private function catalog(): void
    {
        $this->option(ServiceOptionKind::Type, 'type');
        $this->option(ServiceOptionKind::Feature, 'feature');
        $this->option(ServiceOptionKind::Complexity, 'complexity');
        $this->option(ServiceOptionKind::Delay, 'delay');
        $this->em->clear();
    }

    private function selection(): array
    {
        return [
            'type' => $this->code('type'),
            'features' => [$this->code('feature')],
            'complexity' => $this->code('complexity'),
            'delay' => $this->code('delay'),
        ];
    }

    private function token(int $age = 10): string
    {
        $secret = static::getContainer()->getParameter('kernel.secret');
        $payload = (time() - $age) . '.' . bin2hex(random_bytes(8));
        $key = hash_hmac('sha256', 'quote-form-token', $secret, true);

        return $payload . '.' . hash_hmac('sha256', $payload, $key);
    }

    private function question(array $override = []): array
    {
        return array_merge([
            'type' => 'question',
            'name' => 'Example Name',
            'email' => 'example@example.com',
            'message' => 'Example question',
            'locale' => 'fr',
            'consent' => true,
            'consentVersion' => 'example-v1',
            'formToken' => $this->token(),
        ], $override);
    }

    private function currentHash(): string
    {
        $this->post('/quotes/estimate', $this->selection());
        self::assertResponseStatusCodeSame(200);

        return $this->json()['data']['catalogHash'];
    }

    private function detailed(string $hash, array $override = []): array
    {
        return $this->question(array_merge(['type' => 'detailed', 'selection' => $this->selection(), 'catalogHash' => $hash], $override));
    }

    private function post(string $uri, array|string|null $content = null): void
    {
        $body = is_array($content) ? json_encode($content, JSON_THROW_ON_ERROR) : $content;
        $this->client->request('POST', $uri, server: ['CONTENT_TYPE' => 'application/json'], content: $body);
    }

    private function headerTokens(string $name): array
    {
        $value = (string) $this->client->getResponse()->headers->get($name);

        return array_values(array_filter(array_map(fn (string $token) => strtolower(trim($token)), explode(',', $value)), fn (string $token) => $token !== ''));
    }

    private function quotes(): array
    {
        return $this->em->getConnection()->fetchAllAssociative('SELECT * FROM quote ORDER BY id');
    }

    private function queued(): array
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return array_map(static fn ($envelope) => $envelope->getMessage(), $transport->getSent());
    }

    public function testSavedRequestIsQueuedWithOnlyItsReference(): void
    {
        $this->post('/quotes', $this->question());

        self::assertResponseStatusCodeSame(201);
        $reference = $this->json()['data']['reference'];
        self::assertSame($reference, $this->quotes()[0]['reference']);
        self::assertEquals([new QuoteNotification($reference)], $this->queued());
    }

    public function testHoneypotRequestQueuesNothing(): void
    {
        $this->post('/quotes', $this->question(['website' => 'https://example.com', 'formToken' => 'garbage']));

        self::assertResponseStatusCodeSame(201);
        self::assertSame([], $this->queued());
    }

    public function testRefusedRequestQueuesNothing(): void
    {
        $this->post('/quotes', $this->question(['consent' => false]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->queued());
    }

    public function testTokenIsIssuedWithoutWritingAnything(): void
    {
        $before = $this->quotes();

        $this->post('/quotes/token');

        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        self::assertMatchesRegularExpression('/^[0-9]+\.[0-9a-f]{16}\.[0-9a-f]{64}$/', $data['token']);
        self::assertNotFalse(strtotime($data['expiresAt']));
        self::assertSame($before, $this->quotes());
    }

    public function testQuestionIsSavedAndOnlyTheReferenceIsReturned(): void
    {
        $this->post('/quotes', $this->question());

        self::assertResponseStatusCodeSame(201);
        $json = $this->json();
        self::assertSame(['reference', 'createdAt'], array_keys($json['data']));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $json['data']['reference']);

        $rows = $this->quotes();
        self::assertCount(1, $rows);
        self::assertSame($json['data']['reference'], $rows[0]['reference']);
        self::assertSame('question', $rows[0]['type']);
        self::assertSame('new', $rows[0]['status']);
        self::assertSame('fr', $rows[0]['locale']);
        self::assertSame('example-v1', $rows[0]['consent_version']);
        self::assertNull($rows[0]['selection']);
        self::assertNull($rows[0]['estimate']);
        self::assertSame($rows[0]['created_at'], $rows[0]['last_exchange_at']);
        self::assertGreaterThan(strtotime($rows[0]['created_at'] . ' UTC +23 months'), strtotime($rows[0]['purge_after'] . ' UTC'));
    }

    public function testDetailedRequestStoresTheServerSideSnapshot(): void
    {
        $this->catalog();
        $hash = $this->currentHash();

        $this->post('/quotes', $this->detailed($hash));

        self::assertResponseStatusCodeSame(201);
        $rows = $this->quotes();
        self::assertCount(1, $rows);
        $estimate = json_decode($rows[0]['estimate'], true);
        $selection = json_decode($rows[0]['selection'], true);
        self::assertSame(505000, $estimate['low']);
        self::assertSame(670000, $estimate['high']);
        self::assertSame($hash, $estimate['catalogHash']);
        self::assertSame(['type', 'feature', 'complexity', 'delay'], array_column($selection['lines'], 'kind'));
        self::assertSame(300000, $selection['lines'][0]['price']);
    }

    public function testPriceSentByTheClientIsRefused(): void
    {
        $this->catalog();

        $this->post('/quotes', $this->detailed($this->currentHash(), ['price' => 1, 'low' => 1]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
        self::assertSame([], $this->quotes());
    }

    public function testUnknownFieldInTheSelectionIsRefused(): void
    {
        $this->catalog();
        $request = $this->detailed($this->currentHash());
        $request['selection']['price'] = 1;

        $this->post('/quotes', $request);

        self::assertResponseStatusCodeSame(422);
        self::assertContains('selection.price', array_column($this->json()['data']['violations'], 'path'));
    }

    public function testStaleCatalogHashIsAConflictWithTheNewEstimate(): void
    {
        $this->catalog();
        $hash = $this->currentHash();

        $this->em->getConnection()->executeStatement("UPDATE service_option SET price = price + 100 WHERE code = :code", ['code' => $this->code('feature')]);
        $this->post('/quotes', $this->detailed($hash));

        self::assertResponseStatusCodeSame(409);
        $json = $this->json();
        self::assertSame('quote.price_changed', $json['request']['key']);
        self::assertNotSame($hash, $json['data']['catalogHash']);
        self::assertArrayHasKey('low', $json['data']);
        self::assertSame([], $this->quotes());

        $this->post('/quotes', $this->detailed($json['data']['catalogHash']));
        self::assertResponseStatusCodeSame(201);
    }

    public function testConsentIsRequired(): void
    {
        $this->post('/quotes', $this->question(['consent' => false]));

        self::assertResponseStatusCodeSame(422);
        self::assertContains('consent', array_column($this->json()['data']['violations'], 'path'));
        self::assertSame([], $this->quotes());
    }

    public function testInvalidFieldsAreRefusedWithTranslatedKeys(): void
    {
        $this->post('/quotes', $this->question(['email' => 'nope', 'locale' => 'de', 'type' => 'other']));

        self::assertResponseStatusCodeSame(422);
        $keys = array_column($this->json()['data']['violations'], 'key');
        self::assertContains('quote.email.invalid', $keys);
        self::assertContains('quote.locale.invalid', $keys);
        self::assertContains('quote.type.invalid', $keys);
    }

    public function testTokenOutsideTheWindowIsRefused(): void
    {
        $this->post('/quotes', $this->question(['formToken' => $this->token(0)]));
        self::assertResponseStatusCodeSame(422);
        self::assertSame('quote.token_too_early', $this->json()['request']['key']);

        $this->post('/quotes', $this->question(['formToken' => $this->token(7300)]));
        self::assertResponseStatusCodeSame(422);
        self::assertSame('quote.token_expired', $this->json()['request']['key']);

        $this->post('/quotes', $this->question(['formToken' => 'garbage']));
        self::assertResponseStatusCodeSame(422);
        self::assertSame('quote.token_invalid', $this->json()['request']['key']);

        self::assertSame([], $this->quotes());
    }

    public function testHoneypotAnswersLikeASuccessAndSavesNothing(): void
    {
        $this->post('/quotes', $this->question(['website' => 'https://example.com', 'formToken' => 'garbage']));

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['reference', 'createdAt'], array_keys($this->json()['data']));
        self::assertSame([], $this->quotes());
    }

    public function testRequestsAreLimitedToFivePerHour(): void
    {
        for ($index = 0; $index < 5; ++$index) {
            $this->post('/quotes', $this->question(['website' => 'x']));
            self::assertResponseStatusCodeSame(201);
        }

        $this->post('/quotes', $this->question(['website' => 'x']));

        self::assertResponseStatusCodeSame(429);
        self::assertSame('error.too_many_requests', $this->json()['request']['key']);
        self::assertTrue($this->client->getResponse()->headers->has('Retry-After'));
    }

    public function testEstimatesAreLimitedToTwentyPerMinute(): void
    {
        $this->catalog();

        for ($index = 0; $index < 20; ++$index) {
            $this->post('/quotes/estimate', $this->selection());
            self::assertResponseStatusCodeSame(200);
        }

        $this->post('/quotes/estimate', $this->selection());

        self::assertResponseStatusCodeSame(429);
        self::assertSame('error.too_many_requests', $this->json()['request']['key']);
    }

    public function testQuotesCannotBeReadListedChangedOrDeletedPublicly(): void
    {
        $this->post('/quotes', $this->question());
        $reference = $this->json()['data']['reference'];

        $this->client->request('GET', '/quotes');
        self::assertResponseStatusCodeSame(405);

        $this->client->request('GET', '/quotes/' . $reference);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('PUT', '/quotes/' . $reference, server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 404, 405]);

        $this->client->request('DELETE', '/quotes/' . $reference);
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 404, 405]);
        self::assertCount(1, $this->quotes());
    }

    public function testRetryAfterIsExposedToCrossOriginCallers(): void
    {
        $this->client->request('POST', '/quotes/token', server: ['HTTP_ORIGIN' => self::ALLOWED_ORIGIN]);

        self::assertResponseStatusCodeSame(200);
        self::assertContains('retry-after', $this->headerTokens('Access-Control-Expose-Headers'));
    }

    public function testOtherOriginsGetNoCorsHeaders(): void
    {
        $this->client->request('OPTIONS', '/quotes', server: [
            'HTTP_ORIGIN' => self::OTHER_ORIGIN,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
        self::assertNull($this->client->getResponse()->headers->get('Access-Control-Allow-Origin'));

        $this->client->request('POST', '/quotes/token', server: ['HTTP_ORIGIN' => self::OTHER_ORIGIN]);
        self::assertNull($this->client->getResponse()->headers->get('Access-Control-Allow-Origin'));
    }

    public function testPreflightIsAllowedForThePublicQuoteRoutes(): void
    {
        foreach (['/quotes', '/quotes/token', '/quotes/estimate'] as $uri) {
            $this->client->request('OPTIONS', $uri, server: [
                'HTTP_ORIGIN' => self::ALLOWED_ORIGIN,
                'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
                'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
            ]);

            self::assertTrue($this->client->getResponse()->isSuccessful(), $uri);
            self::assertSame(self::ALLOWED_ORIGIN, $this->client->getResponse()->headers->get('Access-Control-Allow-Origin'), $uri);
            self::assertContains('post', $this->headerTokens('Access-Control-Allow-Methods'), $uri);
        }
    }
}
