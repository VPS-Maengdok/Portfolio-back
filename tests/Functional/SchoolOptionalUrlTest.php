<?php

namespace App\Tests\Functional;

use App\Entity\Country;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class SchoolOptionalUrlTest extends DatabaseTestCase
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

        return array_merge(['label' => 'Example school', 'city' => 'Example city', 'country' => $country->getId()], $override);
    }

    public function testASchoolCanBeCreatedWithoutUrl(): void
    {
        $this->send('POST', '/school/', $this->payload());

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->json()['data']['url']);
    }

    public function testASchoolCanBeCreatedWithANullUrl(): void
    {
        $this->send('POST', '/school/', $this->payload(['url' => null]));

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->json()['data']['url']);
    }

    public function testASchoolCanBeUpdatedWithoutUrl(): void
    {
        $this->send('POST', '/school/', $this->payload(['url' => 'https://example.com']));
        $id = $this->json()['data']['id'];

        $this->send('PUT', '/school/' . $id, $this->payload(['label' => 'Renamed school']));

        self::assertResponseStatusCodeSame(200);
        self::assertSame('Renamed school', $this->json()['data']['label']);
        self::assertNull($this->json()['data']['url']);
    }

    public function testAValidUrlIsStored(): void
    {
        $this->send('POST', '/school/', $this->payload(['url' => 'https://example.com/school']));

        self::assertResponseStatusCodeSame(200);
        self::assertSame('https://example.com/school', $this->json()['data']['url']);
    }

    public function testAnInvalidUrlIsRejectedOnCreateAndUpdate(): void
    {
        $this->send('POST', '/school/', $this->payload(['url' => 'javascript:alert(1)']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
        self::assertSame('school.url.invalid', $this->json()['data']['violations'][0]['key']);

        $this->send('POST', '/school/', $this->payload());
        $id = $this->json()['data']['id'];

        $this->send('PUT', '/school/' . $id, $this->payload(['url' => 'not a url']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('school.url.invalid', $this->json()['data']['violations'][0]['key']);
    }
}
