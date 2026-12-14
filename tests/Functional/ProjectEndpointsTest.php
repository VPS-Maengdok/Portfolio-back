<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class ProjectEndpointsTest extends DatabaseTestCase
{
    public function testListReturnsTheStoredProjectInTheRequestedLocale(): void
    {
        $project = $this->createProject('Example project', 'example-project', 'fr', 'en');

        $this->client->request('GET', '/project/?locale=en');

        self::assertResponseStatusCodeSame(200);
        $body = $this->json();
        self::assertSame(200, $body['request']['code']);

        $entries = array_values(array_filter($body['data'], static fn (array $entry): bool => $entry['id'] === $project->getId()));
        self::assertCount(1, $entries);
        self::assertSame('Example project en', $entries[0]['i18n']['label']);
        self::assertSame('example-project', $entries[0]['i18n']['slug']);
        self::assertSame($this->locale('en')->getId(), $entries[0]['i18n']['locale']);
    }

    public function testListIsEmptyWithoutProjects(): void
    {
        $this->client->request('GET', '/project/?locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->json()['data']);
    }

    public function testDetailsOfAnUnknownProjectIsNotFound(): void
    {
        $this->client->request('GET', '/project/2000000000?locale=en');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public function testDetailsWithoutTranslationInTheRequestedLocaleIsNotFound(): void
    {
        $project = $this->createProject('Only French', 'only-french', 'fr');

        $this->client->request('GET', '/project/' . $project->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(404);
        $body = $this->json();
        self::assertSame(404, $body['request']['code']);
        self::assertSame('error.not_found', $body['request']['key']);
        self::assertSame('Resource not found.', $body['request']['msg']);
    }

    public function testDetailsReturnsTheTranslationWhenItExists(): void
    {
        $project = $this->createProject('Bilingual', 'bilingual', 'fr', 'en');

        $this->client->request('GET', '/project/' . $project->getId() . '?locale=fr');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('Bilingual fr', $this->json()['data']['i18n']['label']);
    }
}
