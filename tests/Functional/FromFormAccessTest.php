<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class FromFormAccessTest extends DatabaseTestCase
{
    public static function truthyValues(): iterable
    {
        foreach (['1', 'TRUE', 'true', 'yes'] as $value) {
            yield $value => [$value];
        }
    }

    private function uris(string $value): array
    {
        $project = $this->createProject('Example', 'example', 'fr', 'en');

        return [
            '/project/' . $project->getId() . '?fromForm=' . $value . '&locale=en',
            '/curriculum/first?fromForm=' . $value . '&locale=en',
            '/curriculum/?fromForm=' . $value . '&locale=en',
            '/project/?fromForm=' . $value . '&locale=en',
        ];
    }

    #[DataProvider('truthyValues')]
    public function testAnonymousFromFormIsUnauthorized(string $value): void
    {
        foreach ($this->uris($value) as $uri) {
            $this->client->request('GET', $uri);

            self::assertResponseStatusCodeSame(401, $uri);
            self::assertSame('error.unauthorized', $this->json()['request']['key'], $uri);
        }
    }

    #[DataProvider('truthyValues')]
    public function testNonAdminFromFormIsForbidden(string $value): void
    {
        $server = ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken(['ROLE_USER'])];

        foreach ($this->uris($value) as $uri) {
            $this->client->request('GET', $uri, server: $server);

            self::assertResponseStatusCodeSame(403, $uri);
            $body = $this->json();
            self::assertSame(403, $body['request']['code'], $uri);
            self::assertSame('error.forbidden', $body['request']['key'], $uri);
        }
    }

    #[DataProvider('truthyValues')]
    public function testAdminFromFormReturnsEveryTranslationWithoutAlternates(string $value): void
    {
        $project = $this->createProject('Example', 'example', 'fr', 'en');

        $this->client->request('GET', '/project/' . $project->getId() . '?fromForm=' . $value, server: $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        self::assertCount(2, $data['i18n']);
        self::assertArrayNotHasKey('alternates', $data);
        self::assertArrayNotHasKey('caseStudy', $data);
        self::assertArrayHasKey('durationWeeks', $data);
    }

    public function testFromFormFalseStaysPublic(): void
    {
        $project = $this->createProject('Example', 'example', 'fr', 'en');

        $this->client->request('GET', '/project/' . $project->getId() . '?fromForm=false&locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertArrayHasKey('alternates', $this->json()['data']);
    }

    #[DataProvider('truthyValues')]
    public function testLinkSearchStaysPublicWithFromForm(string $value): void
    {
        $this->client->request('GET', '/link/search?label=unknown&fromForm=' . $value . '&locale=en');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public function testHealthStaysPublicWithFromForm(): void
    {
        $this->client->request('GET', '/health?fromForm=true');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['status' => 'ok'], $this->json());
    }
}
