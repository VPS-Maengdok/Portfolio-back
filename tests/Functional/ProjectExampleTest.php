<?php

namespace App\Tests\Functional;

use App\Entity\Curriculum;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class ProjectExampleTest extends DatabaseTestCase
{
    private function createCurriculum(): void
    {
        $curriculum = (new Curriculum())
            ->setFirstname('Example')
            ->setLastname('Person')
            ->setCity('Example city')
            ->setIsFreelance(false)
            ->setIsAvailable(true)
            ->setHasVisa(false);
        $this->em->persist($curriculum);
        $this->em->flush();
        $this->em->clear();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'creationDate' => '2024-05-01',
            'isHidden' => false,
            'status' => 1,
            'i18n' => [[
                'label' => 'Example project',
                'slug' => 'example-project',
                'description' => 'Description',
                'shortDescription' => 'Short pitch',
                'cvDescription' => 'Cv',
                'locale' => $this->locale('en')->getId(),
            ]],
        ], $overrides);
    }

    private function send(string $method, string $uri, array $payload): void
    {
        $this->client->request($method, $uri, server: array_merge(['CONTENT_TYPE' => 'application/json'], $this->adminHeaders()), content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function create(array $overrides = []): array
    {
        $this->createCurriculum();
        $this->send('POST', '/project/?locale=en', $this->payload($overrides));

        self::assertResponseStatusCodeSame(201);

        return $this->json()['data'];
    }

    private function update(array $created, array $overrides = []): void
    {
        $payload = $this->payload($overrides);
        $payload['i18n'][0]['id'] = $created['i18n'][0]['id'];

        $this->send('PUT', '/project/' . $created['id'] . '?locale=en', $payload);
    }

    private function stored(int $id): bool
    {
        return (bool) $this->em->getConnection()->fetchOne('SELECT is_example FROM project WHERE id = ' . $id);
    }

    public function testTheFlagDefaultsToFalseOnCreation(): void
    {
        $created = $this->create();

        self::assertFalse($created['isExample']);
        self::assertFalse($this->stored($created['id']));
    }

    public function testTheFlagIsStoredAndReadOnEveryFormat(): void
    {
        $created = $this->create(['isExample' => true]);
        $id = $created['id'];

        self::assertTrue($created['isExample']);
        self::assertTrue($this->stored($id));

        $this->client->request('GET', '/project/' . $id . '?locale=en');
        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->json()['data']['isExample']);

        $this->client->request('GET', '/project/?locale=en');
        self::assertResponseStatusCodeSame(200);
        $entries = array_values(array_filter($this->json()['data'], static fn (array $entry): bool => $entry['id'] === $id));
        self::assertTrue($entries[0]['isExample']);

        $this->client->request('GET', '/project/' . $id . '?fromForm=true', server: $this->adminHeaders());
        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->json()['data']['isExample']);
    }

    public function testDetailsExposeTheShortDescriptionOfTheReadLocale(): void
    {
        $id = $this->create()['id'];

        $this->client->request('GET', '/project/' . $id . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('Short pitch', $this->json()['data']['i18n']['shortDescription']);
        self::assertSame('Description', $this->json()['data']['i18n']['description']);
    }

    public function testAPutWithoutTheFieldKeepsTheStoredValue(): void
    {
        $created = $this->create(['isExample' => true]);
        $id = $created['id'];

        $this->update($created);

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->json()['data']['isExample']);
        self::assertTrue($this->stored($id));
    }

    public function testAPutWithANullFieldKeepsTheStoredValue(): void
    {
        $created = $this->create(['isExample' => true]);
        $id = $created['id'];

        $this->update($created, ['isExample' => null]);

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->stored($id));
    }

    public function testAPutWithTheFieldChangesTheValueBothWays(): void
    {
        $created = $this->create();
        $id = $created['id'];

        $this->update($created, ['isExample' => true]);
        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->stored($id));

        $this->update($created, ['isExample' => false]);
        self::assertResponseStatusCodeSame(200);
        self::assertFalse($this->stored($id));
    }

    public function testANonBooleanValueIsRefused(): void
    {
        $id = $this->create()['id'];

        $this->send('PUT', '/project/' . $id . '?locale=en', $this->payload(['isExample' => 'yes']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
        self::assertSame('isExample', $this->json()['data']['violations'][0]['path']);
        self::assertFalse($this->stored($id));
    }
}
