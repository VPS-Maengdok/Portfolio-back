<?php

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LocaleNegotiationTest extends WebTestCase
{
    public static function requests(): iterable
    {
        yield 'default is french' => ['/missing', ['HTTP_ACCEPT_LANGUAGE' => ''], 'Ressource introuvable.'];
        yield 'no preference header is french' => ['/missing', ['HTTP_ACCEPT_LANGUAGE' => '*'], 'Ressource introuvable.'];
        yield 'query english' => ['/missing?locale=en', ['HTTP_ACCEPT_LANGUAGE' => ''], 'Resource not found.'];
        yield 'query korean' => ['/missing?locale=ko', ['HTTP_ACCEPT_LANGUAGE' => ''], '리소스를 찾을 수 없습니다.'];
        yield 'query wins over header' => ['/missing?locale=en', ['HTTP_ACCEPT_LANGUAGE' => 'ko'], 'Resource not found.'];
        yield 'accept-language korean' => ['/missing', ['HTTP_ACCEPT_LANGUAGE' => 'ko-KR,ko;q=0.9,en;q=0.8'], '리소스를 찾을 수 없습니다.'];
        yield 'accept-language unsupported' => ['/missing', ['HTTP_ACCEPT_LANGUAGE' => 'de-DE'], 'Ressource introuvable.'];
        yield 'unsupported query falls back to french' => ['/missing?locale=xx', ['HTTP_ACCEPT_LANGUAGE' => ''], 'Ressource introuvable.'];
    }

    #[DataProvider('requests')]
    public function testMessageFollowsRequestLocaleAndKeyStaysStable(string $uri, array $server, string $expected): void
    {
        $client = static::createClient();
        $client->request('GET', $uri, server: $server);

        $body = json_decode($client->getResponse()->getContent(), true);

        self::assertResponseStatusCodeSame(404);
        self::assertSame($expected, $body['request']['msg']);
        self::assertSame('error.not_found', $body['request']['key']);
        self::assertSame(404, $body['request']['code']);
    }

    public function testMethodNotAllowedIsTranslated(): void
    {
        $client = static::createClient();
        $client->request('POST', '/health?locale=en');

        $body = json_decode($client->getResponse()->getContent(), true);

        self::assertSame('Method not allowed.', $body['request']['msg']);
    }
}
