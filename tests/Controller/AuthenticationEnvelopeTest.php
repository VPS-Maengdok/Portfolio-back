<?php

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AuthenticationEnvelopeTest extends WebTestCase
{
    public static function protectedRequests(): iterable
    {
        yield 'write on a resource' => ['POST', '/project/'];
        yield 'user area' => ['GET', '/user/me'];
    }

    #[Group('database')]
    #[DataProvider('protectedRequests')]
    public function testInvalidTokenReturnsEnvelopeWith401(string $method, string $uri): void
    {
        $client = static::createClient();
        $client->request($method, $uri . '?locale=en', server: [
            'HTTP_AUTHORIZATION' => 'Bearer not-a-real-token',
            'CONTENT_TYPE' => 'application/json',
        ], content: '{}');

        $response = $client->getResponse();
        $body = json_decode($response->getContent(), true);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
        self::assertSame(401, $body['request']['code']);
        self::assertSame('auth.invalid_token', $body['request']['key']);
        self::assertSame('Invalid authentication token.', $body['request']['msg']);
        self::assertSame([], $body['data']);
    }

    #[DataProvider('protectedRequests')]
    public function testMissingTokenReturnsEnvelopeWith401(string $method, string $uri): void
    {
        $client = static::createClient();
        $client->request($method, $uri . '?locale=en', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');

        $response = $client->getResponse();
        $body = json_decode($response->getContent(), true);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
        self::assertSame('error.unauthorized', $body['request']['key']);
        self::assertSame('Authentication required.', $body['request']['msg']);
    }
}
