<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class FromFormAccessTest extends DatabaseTestCase
{
    public function testAnonymousFromFormIsUnauthorized(): void
    {
        $project = $this->createProject('Example', 'example', 'fr');

        $this->client->request('GET', '/project/' . $project->getId() . '?fromForm=true&locale=en');

        self::assertResponseStatusCodeSame(401);
        self::assertSame('error.unauthorized', $this->json()['request']['key']);
    }

    public function testNonAdminFromFormIsForbidden(): void
    {
        $project = $this->createProject('Example', 'example', 'fr');
        $token = $this->createToken(['ROLE_USER']);

        $this->client->request('GET', '/project/' . $project->getId() . '?fromForm=true&locale=en', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        self::assertResponseStatusCodeSame(403);
        $body = $this->json();
        self::assertSame(403, $body['request']['code']);
        self::assertSame('error.forbidden', $body['request']['key']);
    }

    public function testAdminFromFormReturnsEveryTranslation(): void
    {
        $project = $this->createProject('Example', 'example', 'fr', 'en');
        $token = $this->createToken(['ROLE_ADMIN']);

        $this->client->request('GET', '/project/' . $project->getId() . '?fromForm=true', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        self::assertResponseStatusCodeSame(200);
        self::assertCount(2, $this->json()['data']['i18n']);
    }

    public function testLinkSearchStaysPublicWithFromForm(): void
    {
        $this->client->request('GET', '/link/search?label=unknown&fromForm=true&locale=en');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }
}
