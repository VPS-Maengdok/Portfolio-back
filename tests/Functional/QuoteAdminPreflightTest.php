<?php

namespace App\Tests\Functional;

use App\Entity\Quote;
use App\Enum\QuoteType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class QuoteAdminPreflightTest extends DatabaseTestCase
{
    private const ALLOWED_ORIGIN = 'https://allowed.example.test';
    private const OTHER_ORIGIN = 'https://other.example.test';

    private function quote(): Quote
    {
        $quote = new Quote(QuoteType::Question, 'Example Name', 'example@example.com', 'Example message', 'en', 'example-v1', new \DateTimeImmutable('2026-01-01T00:00:00+00:00'));
        $this->em->persist($quote);
        $this->em->flush();
        $this->em->clear();

        return $quote;
    }

    public static function administrationRequests(): iterable
    {
        yield 'details' => ['GET', '/quotes/%s'];
        yield 'status' => ['PUT', '/quotes/%s/status'];
        yield 'delete' => ['DELETE', '/quotes/%s'];
        yield 'export' => ['POST', '/quotes/export'];
        yield 'erasure' => ['POST', '/quotes/erasure'];
        yield 'list' => ['GET', '/quotes'];
    }

    #[DataProvider('administrationRequests')]
    public function testAPreflightOnAnAdministrationUriOnlyAnswersWithTheCorsHeaders(string $method, string $pattern): void
    {
        $quote = $this->quote();
        $uri = str_contains($pattern, '%s') ? sprintf($pattern, $quote->getReference()) : $pattern;

        $this->client->request('OPTIONS', $uri, server: [
            'HTTP_ORIGIN' => self::ALLOWED_ORIGIN,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => $method,
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
        ]);

        $response = $this->client->getResponse();
        self::assertTrue($response->isSuccessful(), $uri);
        self::assertSame('', (string) $response->getContent());
        self::assertSame(self::ALLOWED_ORIGIN, $response->headers->get('Access-Control-Allow-Origin'));
        self::assertNotSame('', (string) $response->headers->get('Access-Control-Allow-Methods'));
        self::assertNull($this->client->getRequest()->attributes->get('_route'));
        self::assertStringNotContainsString($quote->getReference(), (string) $response->getContent());
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM quote WHERE reference = ?', [$quote->getReference()]));
    }

    public function testAPreflightFromAnotherOriginGetsNoCorsHeader(): void
    {
        $quote = $this->quote();

        $this->client->request('OPTIONS', '/quotes/' . $quote->getReference(), server: [
            'HTTP_ORIGIN' => self::OTHER_ORIGIN,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'DELETE',
        ]);

        self::assertNull($this->client->getResponse()->headers->get('Access-Control-Allow-Origin'));
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM quote WHERE reference = ?', [$quote->getReference()]));
    }

    #[DataProvider('administrationRequests')]
    public function testTheRealRequestAfterAPreflightIsStillRefusedWithoutAToken(string $method, string $pattern): void
    {
        $quote = $this->quote();
        $uri = str_contains($pattern, '%s') ? sprintf($pattern, $quote->getReference()) : $pattern;

        $this->client->request($method, $uri, server: ['HTTP_ORIGIN' => self::ALLOWED_ORIGIN, 'CONTENT_TYPE' => 'application/json'], content: '{"email":"example@example.com","status":"in_progress"}');

        self::assertResponseStatusCodeSame(401);
        self::assertSame('error.unauthorized', $this->json()['request']['key']);
        self::assertStringNotContainsString('example@example.com', (string) $this->client->getResponse()->getContent());
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM quote WHERE reference = ?', [$quote->getReference()]));
    }
}
