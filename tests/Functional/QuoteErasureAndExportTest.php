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

    private function call(string $method, string $uri, ?array $headers = null): void
    {
        $this->client->request($method, $uri, server: $headers ?? $this->adminHeaders());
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

        $this->call('GET', '/quotes/export?email=' . rawurlencode('  PERSON@example.COM '));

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

        $this->call('GET', '/quotes/export?email=nobody@example.com');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['email' => 'nobody@example.com', 'count' => 0, 'items' => []], $this->json()['data']);
    }

    public static function invalidEmails(): iterable
    {
        yield 'missing' => [''];
        yield 'empty' => ['?email='];
        yield 'blank' => ['?email=%20%20'];
        yield 'not an address' => ['?email=nope'];
        yield 'two arobases' => ['?email=a@b@example.com'];
        yield 'array' => ['?email[]=a@example.com'];
        yield 'too long' => ['?email=' . str_repeat('a', 175) . '%40example.com'];
    }

    #[DataProvider('invalidEmails')]
    public function testInvalidEmailIsABadRequestWithAStableKeyOnExportAndDeletion(string $query): void
    {
        $quote = $this->quote('person@example.com');

        foreach (['/quotes/export', '/quotes'] as $path) {
            $this->call($path === '/quotes' ? 'DELETE' : 'GET', $path . $query);

            self::assertResponseStatusCodeSame(400, $path . $query);
            self::assertSame('quote.query.invalid_email', $this->json()['request']['key']);
            self::assertStringNotContainsString('person@example.com', (string) $this->client->getResponse()->getContent());
        }
        self::assertSame(1, $this->quoteCount());
        self::assertNotNull($quote->getId());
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

    public function testDeletionByEmailRemovesEveryQuoteOfTheAddressAndReturnsTheCount(): void
    {
        $this->quote('Person@example.com');
        $this->quote('person@example.com');
        $this->quote('person@example.com');
        $other = $this->quote('other@example.com');

        $this->call('DELETE', '/quotes?email=person%40example.com');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['deleted' => 3], $this->json()['data']);
        self::assertSame([$other->getReference()], $this->em->getConnection()->fetchFirstColumn('SELECT reference FROM quote'));

        $this->call('DELETE', '/quotes?email=person%40example.com');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['deleted' => 0], $this->json()['data']);
    }

    public function testDeletionNeverRunsWithoutAnEmail(): void
    {
        $this->quote('person@example.com');
        $this->quote('other@example.com');

        $this->call('DELETE', '/quotes');
        self::assertResponseStatusCodeSame(400);

        $this->call('DELETE', '/quotes?status=new&type=question');
        self::assertResponseStatusCodeSame(400);
        self::assertSame(2, $this->quoteCount());
    }

    public static function protectedRoutes(): iterable
    {
        yield 'export' => ['GET', '/quotes/export?email=person@example.com'];
        yield 'delete by email' => ['DELETE', '/quotes?email=person@example.com'];
        yield 'delete by reference' => ['DELETE', '/quotes/0123456789abcdef0123456789abcdef'];
    }

    #[DataProvider('protectedRoutes')]
    public function testEveryNewRouteRequiresTheAdministratorRole(string $method, string $uri): void
    {
        $this->quote('person@example.com');
        $this->quote('person@example.com');

        $this->call($method, $uri, []);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('error.unauthorized', $this->json()['request']['key']);

        $this->call($method, $uri, ['HTTP_AUTHORIZATION' => 'Bearer ' . str_repeat('0', 64)]);
        self::assertResponseStatusCodeSame(401);

        $this->call($method, $uri, ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken(['ROLE_USER'])]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('error.forbidden', $this->json()['request']['key']);

        self::assertSame(2, $this->quoteCount());
    }

    public function testExportPathIsNotShadowedByTheReferenceRoute(): void
    {
        $router = static::getContainer()->get('router');

        self::assertSame('quote_admin_export', $router->match('/quotes/export')['_route']);
        self::assertSame('quote_admin_details', $router->match('/quotes/' . str_repeat('b', 32))['_route']);
    }
}
