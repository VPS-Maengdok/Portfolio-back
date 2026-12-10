<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthControllerTest extends WebTestCase
{
    public function testHealthIsPublicAndStatic(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health');

        self::assertResponseStatusCodeSame(200);
        self::assertJsonStringEqualsJsonString('{"status":"ok"}', $client->getResponse()->getContent());
    }

    public function testMethodNotAllowedReturnsEnvelopeWith405(): void
    {
        $client = static::createClient();
        $client->request('POST', '/health');

        self::assertResponseStatusCodeSame(405);
        $body = json_decode($client->getResponse()->getContent(), true);
        self::assertSame(405, $body['request']['code']);
        self::assertSame('error.method_not_allowed', $body['request']['key']);
    }

    public function testUnknownRouteReturnsEnvelopeWith404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/does-not-exist');

        self::assertResponseStatusCodeSame(404);
        $body = json_decode($client->getResponse()->getContent(), true);
        self::assertSame('error.not_found', $body['request']['key']);
    }

    public function testWriteWithoutTokenReturns401(): void
    {
        $client = static::createClient();
        $client->request('POST', '/project/', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');

        self::assertResponseStatusCodeSame(401);
    }
}
