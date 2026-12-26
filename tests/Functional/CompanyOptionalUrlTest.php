<?php

namespace App\Tests\Functional;

use App\Entity\Country;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class CompanyOptionalUrlTest extends DatabaseTestCase
{
    private function send(string $method, string $uri, array $content): void
    {
        $this->client->request($method, $uri, server: array_merge(['CONTENT_TYPE' => 'application/json'], $this->adminHeaders()), content: json_encode($content, JSON_THROW_ON_ERROR));
    }

    private function payload(array $override = []): array
    {
        $country = new Country();
        $this->em->persist($country);
        $this->em->flush();

        return array_merge(['label' => 'Example company', 'city' => 'Example city', 'country' => $country->getId()], $override);
    }

    public function testACompanyCanBeCreatedWithoutUrl(): void
    {
        $this->send('POST', '/company/', $this->payload());

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->json()['data']['url']);
    }

    public function testACompanyCanBeCreatedWithANullUrl(): void
    {
        $this->send('POST', '/company/', $this->payload(['url' => null]));

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->json()['data']['url']);
    }

    public function testACompanyCanBeUpdatedWithoutUrl(): void
    {
        $this->send('POST', '/company/', $this->payload(['url' => 'https://example.com']));
        $id = $this->json()['data']['id'];

        $this->send('PUT', '/company/' . $id, $this->payload(['label' => 'Renamed company']));

        self::assertResponseStatusCodeSame(200);
        self::assertSame('Renamed company', $this->json()['data']['label']);
        self::assertNull($this->json()['data']['url']);
    }

    public function testAValidUrlIsStored(): void
    {
        $this->send('POST', '/company/', $this->payload(['url' => 'https://example.com/company']));

        self::assertResponseStatusCodeSame(200);
        self::assertSame('https://example.com/company', $this->json()['data']['url']);
    }

    public function testAnInvalidUrlIsRejectedOnCreateAndUpdate(): void
    {
        $this->send('POST', '/company/', $this->payload(['url' => 'javascript:alert(1)']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
        self::assertSame('company.url.invalid', $this->json()['data']['violations'][0]['key']);

        $this->send('POST', '/company/', $this->payload());
        $id = $this->json()['data']['id'];

        $this->send('PUT', '/company/' . $id, $this->payload(['url' => 'not a url']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('company.url.invalid', $this->json()['data']['violations'][0]['key']);
    }
}
