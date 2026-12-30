<?php

namespace App\Tests\Contract;

use App\Entity\ServiceOption;
use App\Entity\ServiceOptionI18n;
use App\Enum\ServiceOptionKind;
use App\Tests\Functional\DatabaseTestCase;
use App\Tests\Support\MiniJsonSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

#[Group('database')]
final class QuoteContractConformanceTest extends DatabaseTestCase
{
    private const CONTRACT = __DIR__ . '/../../docs/openapi/public.yaml';

    private array $document;
    private MiniJsonSchema $schema;
    private string $suffix;
    private bool $rotateClient = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->document = Yaml::parseFile(self::CONTRACT);
        $this->schema = new MiniJsonSchema($this->document);
        $this->suffix = bin2hex(random_bytes(4));
    }

    private function code(string $name): string
    {
        return 'example-' . $name . '-' . $this->suffix;
    }

    private function catalog(): void
    {
        foreach ([[ServiceOptionKind::Type, 'type'], [ServiceOptionKind::Feature, 'feature'], [ServiceOptionKind::Complexity, 'complexity'], [ServiceOptionKind::Delay, 'delay']] as [$kind, $name]) {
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
        }

        $this->em->flush();
        $this->em->clear();
    }

    private function selection(array $override = []): array
    {
        return array_merge([
            'type' => $this->code('type'),
            'features' => [$this->code('feature')],
            'complexity' => $this->code('complexity'),
            'delay' => $this->code('delay'),
        ], $override);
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

    private function detailed(string $hash, array $override = []): array
    {
        return $this->question(array_merge(['type' => 'detailed', 'selection' => $this->selection(), 'catalogHash' => $hash], $override));
    }

    private function post(string $uri, array|string $content = ''): void
    {
        $body = is_array($content) ? json_encode($content, JSON_THROW_ON_ERROR) : $content;

        if ($this->rotateClient) {
            $this->client->setServerParameter('REMOTE_ADDR', sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254)));
        }

        $this->client->request('POST', $uri, server: ['CONTENT_TYPE' => 'application/json'], content: $body);
    }

    private function currentHash(): string
    {
        $this->post('/quotes/estimate', $this->selection());
        self::assertResponseStatusCodeSame(200);

        return $this->json()['data']['catalogHash'];
    }

    private function quoteCount(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM quote');
    }

    private function conforms(string $path, int $status): array
    {
        self::assertResponseStatusCodeSame($status);

        $response = $this->document['paths'][$path]['post']['responses'][(string) $status] ?? self::fail(sprintf('%s documents no %d response', $path, $status));
        if (isset($response['$ref'])) {
            $response = $this->document['components']['responses'][basename($response['$ref'])];
        }

        $content = (string) $this->client->getResponse()->getContent();
        $errors = $this->schema->errors(json_decode($content, false, 512, JSON_THROW_ON_ERROR), $response['content']['application/json']['schema']);
        self::assertSame([], $errors, sprintf("%s %d does not match the contract:\n%s\n%s", $path, $status, implode("\n", $errors), $content));

        return $this->json();
    }

    private function assertViolation(array $json, string $path, ?string $key): void
    {
        self::assertSame('error.validation_failed', $json['request']['key']);

        $matching = array_filter($json['data']['violations'], fn (array $violation) => $violation['path'] === $path && ($violation['key'] ?? null) === $key);
        self::assertNotEmpty($matching, sprintf('No violation %s on %s in %s', json_encode($key), $path, json_encode($json['data']['violations'])));
    }

    public function testEstimateResponsesMatchTheContract(): void
    {
        $this->catalog();

        $this->post('/quotes/estimate?locale=en', $this->selection());
        $this->conforms('/quotes/estimate', 200);

        $this->post('/quotes/estimate', '');
        $json = $this->conforms('/quotes/estimate', 400);
        self::assertSame('error.bad_request', $json['request']['key']);
        self::assertSame([], $json['data']);

        $this->post('/quotes/estimate', '{not json');
        $this->conforms('/quotes/estimate', 400);

        $this->client->request('GET', '/quotes/estimate');
        $this->conforms('/quotes/estimate', 405);

        $this->post('/quotes/estimate', $this->selection(['type' => $this->code('unknown')]));
        $json = $this->conforms('/quotes/estimate', 422);
        self::assertSame('quote.option_unavailable', $json['request']['key']);
        self::assertSame([], $json['data']);

        $this->post('/quotes/estimate', ['type' => 'Bad Code']);
        $this->conforms('/quotes/estimate', 422);
    }

    public function testBodiesThatAreNotObjectsAreRefusedWithViolations(): void
    {
        foreach (['/quotes/estimate', '/quotes'] as $path) {
            foreach (['[1,2]', '"text"', '123', 'null', '[]'] as $body) {
                $this->post($path, $body);
                $json = $this->conforms($path, 422);
                self::assertSame('error.validation_failed', $json['request']['key'], $path . ' ' . $body);
            }

            $this->post($path, '');
            $this->conforms($path, 400);
        }

        self::assertSame(0, $this->quoteCount());
    }

    public function testTokenResponsesMatchTheContract(): void
    {
        $this->post('/quotes/token');
        $json = $this->conforms('/quotes/token', 200);
        self::assertSame(['token', 'expiresAt'], array_keys($json['data']));

        $this->client->request('GET', '/quotes/token');
        $this->conforms('/quotes/token', 405);
    }

    public function testQuoteCreationResponsesMatchTheContract(): void
    {
        $this->catalog();
        $hash = $this->currentHash();

        $this->post('/quotes', $this->question());
        $json = $this->conforms('/quotes', 201);
        self::assertSame('success', $json['request']['result']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $json['data']['reference']);

        $this->post('/quotes', $this->detailed($hash));
        $this->conforms('/quotes', 201);

        $this->post('/quotes', '');
        $this->conforms('/quotes', 400);

        $this->post('/quotes', '{not json');
        $this->conforms('/quotes', 400);

        $this->client->request('PATCH', '/quotes');
        $this->conforms('/quotes', 405);

        $this->post('/quotes', $this->question(['email' => 'nope']));
        $this->conforms('/quotes', 422);

        self::assertSame(2, $this->quoteCount());
    }

    public static function violations(): iterable
    {
        yield 'type' => ['question', ['type' => 'other'], 'type', 'quote.type.invalid'];
        yield 'name empty' => ['question', ['name' => ''], 'name', 'quote.name.invalid'];
        yield 'name too long' => ['question', ['name' => str_repeat('a', 121)], 'name', 'quote.name.invalid'];
        yield 'email' => ['question', ['email' => 'nope'], 'email', 'quote.email.invalid'];
        yield 'email too long' => ['question', ['email' => str_repeat('a', 176) . '@x.fr'], 'email', 'quote.email.invalid'];
        yield 'message empty' => ['question', ['message' => ''], 'message', 'quote.message.invalid'];
        yield 'message too long' => ['question', ['message' => str_repeat('a', 5001)], 'message', 'quote.message.invalid'];
        yield 'locale' => ['question', ['locale' => 'de'], 'locale', 'quote.locale.invalid'];
        yield 'consent false' => ['question', ['consent' => false], 'consent', 'quote.consent.required'];
        yield 'consent version empty' => ['question', ['consentVersion' => ''], 'consentVersion', 'quote.consent_version.invalid'];
        yield 'consent version too long' => ['question', ['consentVersion' => str_repeat('a', 33)], 'consentVersion', 'quote.consent_version.invalid'];
        yield 'form token empty' => ['question', ['formToken' => ''], 'formToken', 'quote.form_token.required'];
        yield 'form token too long' => ['question', ['formToken' => str_repeat('a', 129)], 'formToken', 'quote.form_token.required'];
        yield 'detailed without selection' => ['detailed', ['selection' => null], 'selection', 'quote.selection.required'];
        yield 'question with selection' => ['question', ['selection' => ['type' => 'a', 'complexity' => 'b', 'delay' => 'c']], 'selection', 'quote.selection.not_allowed'];
        yield 'detailed without catalog hash' => ['detailed', ['catalogHash' => null], 'catalogHash', 'quote.catalog_hash.required'];
        yield 'detailed with malformed catalog hash' => ['detailed', ['catalogHash' => 'xyz'], 'catalogHash', 'quote.catalog_hash.invalid'];
        yield 'question with catalog hash' => ['question', ['catalogHash' => '0f1e2d3c4b5a69788796a5b4c3d2e1f00f1e2d3c4b5a69788796a5b4c3d2e1f0'], 'catalogHash', 'quote.catalog_hash.not_allowed'];
        yield 'unknown field' => ['question', ['price' => 10], 'price', 'quote.fields.unknown'];
        yield 'unknown field in selection' => ['detailed', ['selection' => ['type' => 'a', 'complexity' => 'b', 'delay' => 'c', 'price' => 1]], 'selection.price', 'quote.fields.unknown'];
        yield 'malformed code in selection' => ['detailed', ['selection' => ['type' => 'Bad Code', 'complexity' => 'b', 'delay' => 'c']], 'selection.type', 'quote.code.invalid'];
        yield 'duplicated features' => ['detailed', ['selection' => ['type' => 'a', 'complexity' => 'b', 'delay' => 'c', 'features' => ['x', 'x']]], 'selection.features', 'quote.features.duplicate'];
        yield 'too many features' => ['detailed', ['selection' => ['type' => 'a', 'complexity' => 'b', 'delay' => 'c', 'features' => array_map(fn (int $i) => 'f-' . $i, range(1, 51))]], 'selection.features', 'quote.features.too_many'];
    }

    #[DataProvider('violations')]
    public function testEachViolationKeyIsReportedWithItsPath(string $base, array $override, string $path, string $key): void
    {
        $hash = str_repeat('a', 64);
        $payload = $base === 'detailed' ? $this->detailed($hash, $override) : $this->question($override);

        $this->post('/quotes', $payload);

        $json = $this->conforms('/quotes', 422);
        $this->assertViolation($json, $path, $key);
        self::assertSame(0, $this->quoteCount());
    }

    public static function estimateViolations(): iterable
    {
        yield 'malformed code' => [['type' => 'Bad Code', 'complexity' => 'b', 'delay' => 'c'], 'type', 'quote.code.invalid'];
        yield 'unknown field' => [['type' => 'a', 'complexity' => 'b', 'delay' => 'c', 'price' => 1], 'price', 'quote.fields.unknown'];
        yield 'duplicated features' => [['type' => 'a', 'complexity' => 'b', 'delay' => 'c', 'features' => ['x', 'x']], 'features', 'quote.features.duplicate'];
        yield 'too many features' => [['type' => 'a', 'complexity' => 'b', 'delay' => 'c', 'features' => array_map(fn (int $i) => 'f-' . $i, range(1, 51))], 'features', 'quote.features.too_many'];
        yield 'missing type has no key' => [['complexity' => 'b', 'delay' => 'c'], 'type', null];
    }

    #[DataProvider('estimateViolations')]
    public function testEstimateViolationsCarryTheirKeyAndPath(array $payload, string $path, ?string $key): void
    {
        $this->post('/quotes/estimate', $payload);

        $this->assertViolation($this->conforms('/quotes/estimate', 422), $path, $key);
    }

    public function testNullSelectionAndCatalogHashAreToleratedOnAQuestion(): void
    {
        $this->post('/quotes', $this->question(['selection' => null, 'catalogHash' => null]));

        $this->conforms('/quotes', 201);
        self::assertSame(1, $this->quoteCount());
    }

    public function testFormTokenErrorsHaveTheirOwnKeyAndAnEmptyData(): void
    {
        $cases = [
            'quote.token_invalid' => 'garbage',
            'quote.token_too_early' => $this->token(0),
            'quote.token_expired' => $this->token(7300),
        ];

        foreach ($cases as $key => $token) {
            $this->post('/quotes', $this->question(['formToken' => $token]));

            $json = $this->conforms('/quotes', 422);
            self::assertSame($key, $json['request']['key']);
            self::assertSame([], $json['data']);
        }

        self::assertSame(0, $this->quoteCount());
    }

    public function testTokenWindowEdgesAreRespectedDespiteClockTicks(): void
    {
        $this->post('/quotes', $this->question(['formToken' => $this->token(1)]));
        self::assertSame('quote.token_too_early', $this->json()['request']['key']);

        $this->post('/quotes', $this->question(['formToken' => $this->token(4)]));
        self::assertResponseStatusCodeSame(201);

        $this->post('/quotes', $this->question(['formToken' => $this->token(7198)]));
        self::assertResponseStatusCodeSame(201);

        $this->post('/quotes', $this->question(['formToken' => $this->token(7203)]));
        self::assertSame('quote.token_expired', $this->json()['request']['key']);
    }

    public function testOptionUnavailableOnTheQuoteRoute(): void
    {
        $this->catalog();
        $hash = $this->currentHash();

        $this->post('/quotes', $this->detailed($hash, ['selection' => $this->selection(['type' => $this->code('missing')])]));

        $json = $this->conforms('/quotes', 422);
        self::assertSame('quote.option_unavailable', $json['request']['key']);
        self::assertSame(0, $this->quoteCount());
    }

    public function testStaleCatalogIsAConflictWithTheRecomputedEstimateAndNothingIsWritten(): void
    {
        $this->catalog();
        $hash = $this->currentHash();

        $this->em->getConnection()->executeStatement('UPDATE service_option SET price = price + 100 WHERE code = :code', ['code' => $this->code('feature')]);
        $this->post('/quotes', $this->detailed($hash));

        $json = $this->conforms('/quotes', 409);
        self::assertSame('Conflict', $json['request']['result']);
        self::assertSame('quote.price_changed', $json['request']['key']);
        self::assertNotSame($hash, $json['data']['catalogHash']);
        self::assertSame(0, $this->quoteCount());
    }

    public function testTwentyFirstEstimateIsRateLimitedWithARetryAfter(): void
    {
        $this->rotateClient = false;
        $this->catalog();

        for ($index = 0; $index < 20; ++$index) {
            $this->post('/quotes/estimate', $this->selection());
            self::assertResponseStatusCodeSame(200);
        }

        $this->post('/quotes/estimate', $this->selection());

        $this->assertRateLimited('/quotes/estimate');
    }

    public function testSixthRequestIsRateLimitedAndRefusedRequestsConsumeTheQuota(): void
    {
        $this->rotateClient = false;

        for ($index = 0; $index < 5; ++$index) {
            $this->post('/quotes', $this->question(['email' => 'nope']));
            self::assertResponseStatusCodeSame(422);
        }

        $this->post('/quotes', $this->question());

        $this->assertRateLimited('/quotes');
        self::assertSame(0, $this->quoteCount());
    }

    private function assertRateLimited(string $path): void
    {
        $json = $this->conforms($path, 429);
        $retryAfter = $this->client->getResponse()->headers->get('Retry-After');

        self::assertSame('error.too_many_requests', $json['request']['key']);
        self::assertSame([], $json['data']);
        self::assertMatchesRegularExpression('/^[0-9]+$/', (string) $retryAfter);
        self::assertGreaterThanOrEqual(1, (int) $retryAfter);
    }
}
