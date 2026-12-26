<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class LinkOptionalUrlsTest extends DatabaseTestCase
{
    private function send(string $method, string $uri, array $content): void
    {
        $this->client->request($method, $uri, server: array_merge(['CONTENT_TYPE' => 'application/json'], $this->adminHeaders()), content: json_encode($content, JSON_THROW_ON_ERROR));
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'icon' => 'github',
            'isProject' => false,
            'i18n' => [['label' => 'Example link', 'locale' => $this->locale('en')->getId()]],
        ], $override);
    }

    private function createLink(array $override = []): int
    {
        $this->send('POST', '/link/', $this->payload($override));

        self::assertResponseStatusCodeSame(200);

        return $this->json()['data']['id'];
    }

    private function stored(int $id): array
    {
        return $this->em->getConnection()->fetchAssociative('SELECT url, repository_url FROM link WHERE id = ' . $id);
    }

    public function testALinkCanBeCreatedWithoutUrls(): void
    {
        $id = $this->createLink();

        self::assertSame(['url' => null, 'repository_url' => null], $this->stored($id));
    }

    public function testALinkCanBeCreatedWithNullUrls(): void
    {
        $id = $this->createLink(['url' => null, 'repositoryUrl' => null]);

        self::assertSame(['url' => null, 'repository_url' => null], $this->stored($id));
    }

    public function testValidUrlsAreStored(): void
    {
        $id = $this->createLink(['url' => 'https://example.com/a', 'repositoryUrl' => 'https://example.com/b']);

        self::assertSame(['url' => 'https://example.com/a', 'repository_url' => 'https://example.com/b'], $this->stored($id));
    }

    public function testALinkCanBeUpdatedWithoutUrlsWhichClearsThem(): void
    {
        $id = $this->createLink(['url' => 'https://example.com/a', 'repositoryUrl' => 'https://example.com/b']);
        $i18nId = (int) $this->em->getConnection()->fetchOne('SELECT id FROM link_i18n WHERE link_id = ' . $id);

        $this->send('PUT', '/link/' . $id, $this->payload([
            'icon' => 'gitlab',
            'i18n' => [['id' => $i18nId, 'label' => 'Renamed link', 'locale' => $this->locale('en')->getId()]],
        ]));

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['url' => null, 'repository_url' => null], $this->stored($id));
    }
}
