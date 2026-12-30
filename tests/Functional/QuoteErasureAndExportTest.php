<?php

namespace App\Tests\Functional;

use App\Entity\Quote;
use App\Enum\QuoteType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class QuoteErasureAndExportTest extends DatabaseTestCase
{
    private function quote(string $email, string $createdAt = '2026-01-01T00:00:00+00:00', QuoteType $type = QuoteType::Question): Quote
    {
        $quote = new Quote($type, 'Example Name', $email, 'Example message', 'en', 'example-v1', new \DateTimeImmutable($createdAt));
        $this->em->persist($quote);
        $this->em->flush();
        $this->em->clear();

        return $quote;
    }

    private function call(string $method, string $uri, array|string|null $body = null, ?array $headers = null): void
    {
        $content = is_array($body) ? json_encode($body, JSON_THROW_ON_ERROR) : $body;
        $this->client->request($method, $uri, server: ($headers ?? $this->adminHeaders()) + ['CONTENT_TYPE' => 'application/json'], content: $content);
    }

    private function quoteCount(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM quote');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->em->getConnection()->executeStatement('DELETE FROM quote');
    }

    public function testExportReturnsEveryQuoteOfTheAddressIgnoringCaseAndSpaces(): void
    {
        $first = $this->quote('Person@Example.com', '2026-01-01T00:00:00+00:00');
        $second = $this->quote('person@example.com', '2026-02-01T00:00:00+00:00', QuoteType::Detailed);
        $this->quote('other@example.com');
        $this->quote('person@example.com.other.test');

        $this->call('POST', '/quotes/export', ['email' => '  PERSON@example.COM ']);

        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        self::assertSame('person@example.com', $data['email']);
        self::assertSame(2, $data['count']);
        self::assertSame([$first->getReference(), $second->getReference()], array_column($data['items'], 'reference'));
        $encoded = json_encode($data);
        foreach (['ipHash', 'catalogHash', 'tokenHash', 'token_hash'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $encoded);
        }
        self::assertSame(4, $this->quoteCount());
    }

    public function testExportWithoutMatchIsAnEmptyList(): void
    {
        $this->quote('other@example.com');

        $this->call('POST', '/quotes/export', ['email' => 'nobody@example.com']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['email' => 'nobody@example.com', 'count' => 0, 'items' => []], $this->json()['data']);
    }

    public static function invalidEmailBodies(): iterable
    {
        yield 'missing' => ['{}'];
        yield 'null' => ['{"email":null}'];
        yield 'empty' => ['{"email":""}'];
        yield 'blank' => ['{"email":"   "}'];
        yield 'not an address' => ['{"email":"nope"}'];
        yield 'two arobases' => ['{"email":"a@b@example.com"}'];
        yield 'array' => ['{"email":["a@example.com"]}'];
        yield 'object' => ['{"email":{"value":"a@example.com"}}'];
        yield 'number' => ['{"email":12}'];
        yield 'list body' => ['["a@example.com"]'];
        yield 'too long' => ['{"email":"' . str_repeat('a', 175) . '@example.com"}'];
    }

    #[DataProvider('invalidEmailBodies')]
    public function testInvalidEmailIsABadRequestWithAStableKeyOnExportAndErasure(string $body): void
    {
        $this->quote('person@example.com');

        foreach (['/quotes/export', '/quotes/erasure'] as $path) {
            $this->call('POST', $path, $body);

            self::assertResponseStatusCodeSame(400, $path . $body);
            self::assertSame('quote.query.invalid_email', $this->json()['request']['key']);
            self::assertStringNotContainsString('person@example.com', (string) $this->client->getResponse()->getContent());
        }
        self::assertSame(1, $this->quoteCount());
    }

    public static function unreadableBodies(): iterable
    {
        yield 'empty body' => [''];
        yield 'malformed json' => ['{not json'];
        yield 'scalar' => ['"person@example.com"'];
    }

    #[DataProvider('unreadableBodies')]
    public function testEmptyOrMalformedBodyIsABadRequest(string $body): void
    {
        $this->quote('person@example.com');

        foreach (['/quotes/export', '/quotes/erasure'] as $path) {
            $this->call('POST', $path, $body);

            self::assertResponseStatusCodeSame(400, $path);
            self::assertSame('error.bad_request', $this->json()['request']['key']);
        }
        self::assertSame(1, $this->quoteCount());
    }

    public function testTheEmailInTheUrlIsIgnored(): void
    {
        $this->quote('person@example.com');

        $this->call('POST', '/quotes/erasure?email=person%40example.com', '{}');

        self::assertResponseStatusCodeSame(400);
        self::assertSame(1, $this->quoteCount());
    }

    public function testTheOldRoutesWithTheEmailInTheUrlAreGone(): void
    {
        $this->quote('person@example.com');

        $this->call('GET', '/quotes/export?email=person%40example.com');
        self::assertContains($this->client->getResponse()->getStatusCode(), [404, 405]);

        $this->call('DELETE', '/quotes?email=person%40example.com');
        self::assertContains($this->client->getResponse()->getStatusCode(), [404, 405]);
        self::assertSame(1, $this->quoteCount());
    }

    public static function wildcardAddresses(): iterable
    {
        yield 'underscore' => ['a_b@example.com', ['axb@example.com', 'a%b@example.com', 'aXb@example.com']];
        yield 'percent' => ['a%b@example.com', ['axb@example.com', 'a_b@example.com', 'aXb@example.com']];
    }

    #[DataProvider('wildcardAddresses')]
    public function testLikeWildcardsAreLiteralOnExportAndErasure(string $address, array $others): void
    {
        $target = $this->quote($address);
        $otherReferences = [];
        foreach ($others as $other) {
            $otherReferences[] = $this->quote($other)->getReference();
        }
        sort($otherReferences);

        $this->call('POST', '/quotes/export', ['email' => $address]);
        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        self::assertSame(1, $data['count']);
        self::assertSame([$target->getReference()], array_column($data['items'], 'reference'));
        self::assertSame($address, $data['items'][0]['email']);

        $this->call('POST', '/quotes/erasure', ['email' => $address]);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['deleted' => 1], $this->json()['data']);
        $remaining = $this->em->getConnection()->fetchFirstColumn('SELECT reference FROM quote');
        sort($remaining);
        self::assertSame($otherReferences, $remaining);
    }

    public function testDeletionByReferenceRemovesOnlyThatQuote(): void
    {
        $target = $this->quote('person@example.com');
        $kept = $this->quote('person@example.com');

        $this->call('DELETE', '/quotes/' . $target->getReference());

        self::assertResponseStatusCodeSame(200);
        self::assertSame('success.deleted', $this->json()['request']['key']);
        self::assertSame(['deleted' => 1], $this->json()['data']);
        self::assertSame([$kept->getReference()], $this->em->getConnection()->fetchFirstColumn('SELECT reference FROM quote'));
    }

    public function testDeletionOfAnUnknownReferenceIsANotFound(): void
    {
        $this->quote('person@example.com');

        $this->call('DELETE', '/quotes/' . str_repeat('a', 32));

        self::assertResponseStatusCodeSame(404);
        self::assertSame('quote.not_found', $this->json()['request']['key']);
        self::assertSame(1, $this->quoteCount());
    }

    public function testErasureByEmailRemovesEveryQuoteOfTheAddressAndReturnsTheCount(): void
    {
        $this->quote('Person@example.com');
        $this->quote('person@example.com');
        $this->quote('person@example.com');
        $other = $this->quote('other@example.com');

        $this->call('POST', '/quotes/erasure', ['email' => 'person@example.com']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('success.deleted', $this->json()['request']['key']);
        self::assertSame(['deleted' => 3], $this->json()['data']);
        self::assertSame([$other->getReference()], $this->em->getConnection()->fetchFirstColumn('SELECT reference FROM quote'));

        $this->call('POST', '/quotes/erasure', ['email' => 'person@example.com']);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['deleted' => 0], $this->json()['data']);
    }

    public static function protectedRoutes(): iterable
    {
        yield 'export' => ['POST', '/quotes/export', '{"email":"person@example.com"}'];
        yield 'erasure' => ['POST', '/quotes/erasure', '{"email":"person@example.com"}'];
        yield 'delete by reference' => ['DELETE', '/quotes/0123456789abcdef0123456789abcdef', ''];
    }

    #[DataProvider('protectedRoutes')]
    public function testEveryNewRouteRequiresTheAdministratorRole(string $method, string $uri, string $body): void
    {
        $this->quote('person@example.com');
        $this->quote('person@example.com');

        $this->call($method, $uri, $body, []);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('error.unauthorized', $this->json()['request']['key']);

        $this->call($method, $uri, $body, ['HTTP_AUTHORIZATION' => 'Bearer ' . str_repeat('0', 64)]);
        self::assertResponseStatusCodeSame(401);

        $this->call($method, $uri, $body, ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken(['ROLE_USER'])]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('error.forbidden', $this->json()['request']['key']);

        self::assertSame(2, $this->quoteCount());
    }

    public function testRoutesAreNotShadowedAndThePublicCreationStaysOpen(): void
    {
        $router = static::getContainer()->get('router');
        $router->getContext()->setMethod('POST');

        self::assertSame('quote_admin_export', $router->match('/quotes/export')['_route']);
        self::assertSame('quote_admin_erasure', $router->match('/quotes/erasure')['_route']);
        self::assertSame('quote_create', $router->match('/quotes')['_route']);
        self::assertSame('quote_estimate', $router->match('/quotes/estimate')['_route']);
        self::assertSame('quote_token', $router->match('/quotes/token')['_route']);

        $router->getContext()->setMethod('GET');
        self::assertSame('quote_admin_details', $router->match('/quotes/' . str_repeat('b', 32))['_route']);
    }

    public function testPublicCreationRoutesAreStillOpenWithoutToken(): void
    {
        $this->client->request('POST', '/quotes/token');
        self::assertResponseStatusCodeSame(200);
    }
}
