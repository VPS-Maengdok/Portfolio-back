<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class ApiEnvelopeTest extends DatabaseTestCase
{
    private function send(string $method, string $uri, array $payload, string $token): void
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ], content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function projectPayload(array $i18n, array $overrides = []): array
    {
        return array_merge([
            'creationDate' => '2024-05-01',
            'isHidden' => false,
            'status' => 1,
            'i18n' => [array_merge([
                'label' => 'Label',
                'slug' => 'label',
                'description' => 'Description',
                'shortDescription' => 'Short',
                'cvDescription' => 'Cv',
                'locale' => $this->locale('en')->getId(),
            ], $i18n)],
        ], $overrides);
    }

    private function createCurriculum(): void
    {
        $curriculum = (new \App\Entity\Curriculum())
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

    private function assertEnvelope(int $status, string $key): array
    {
        self::assertResponseStatusCodeSame($status);
        $body = $this->json();
        self::assertSame($status, $body['request']['code']);
        self::assertSame($key, $body['request']['key']);
        self::assertNotSame($key, $body['request']['msg']);
        self::assertArrayHasKey('data', $body);

        return $body;
    }

    public function testSuccessEnvelope(): void
    {
        $this->client->request('GET', '/project/?locale=en');

        self::assertResponseStatusCodeSame(200);
        $body = $this->json();
        self::assertSame('success', $body['request']['result']);
        self::assertSame(200, $body['request']['code']);
    }

    public function testNotFoundEnvelope(): void
    {
        $this->client->request('GET', '/project/2000000000?locale=en');

        $this->assertEnvelope(404, 'error.not_found');
    }

    public function testUnauthorizedEnvelope(): void
    {
        $this->client->request('POST', '/project/', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');

        $this->assertEnvelope(401, 'error.unauthorized');
    }

    public function testValidationEnvelopeCarriesTheViolations(): void
    {
        $token = $this->createToken(['ROLE_ADMIN']);

        $this->send('POST', '/project/?locale=en', $this->projectPayload([], ['isHidden' => null]), $token);

        $body = $this->assertEnvelope(422, 'error.validation_failed');
        $paths = array_column($body['data']['violations'], 'path');
        self::assertContains('isHidden', $paths);
        foreach ($body['data']['violations'] as $violation) {
            self::assertNotSame('', $violation['msg']);
        }
    }

    public function testMissingCurriculumReturnsAStableKey(): void
    {
        $token = $this->createToken(['ROLE_ADMIN']);

        $this->send('POST', '/project/?locale=en', $this->projectPayload([]), $token);

        $this->assertEnvelope(404, 'relation.curriculum_missing');
    }

    public function testUnknownRelatedResourceReturnsAStableKey(): void
    {
        $this->createCurriculum();
        $token = $this->createToken(['ROLE_ADMIN']);

        $this->send('POST', '/project/?locale=en', $this->projectPayload([], ['company' => 2000000000]), $token);

        $this->assertEnvelope(404, 'relation.not_found');
    }

    public function testUnknownCollectionItemReturnsAStableKey(): void
    {
        $this->createCurriculum();
        $token = $this->createToken(['ROLE_ADMIN']);

        $this->send('POST', '/project/?locale=en', $this->projectPayload([], ['tag' => [2000000000]]), $token);

        $this->assertEnvelope(404, 'relation.not_found');
    }

    public function testUnknownLocaleInThePayloadReturnsAStableKey(): void
    {
        $this->createCurriculum();
        $token = $this->createToken(['ROLE_ADMIN']);

        $this->send('POST', '/project/?locale=en', $this->projectPayload(['locale' => 2000000000]), $token);

        $this->assertEnvelope(404, 'i18n.locale_not_found');
    }

    public function testDuplicateTranslationIsAConflict(): void
    {
        $this->createCurriculum();
        $token = $this->createToken(['ROLE_ADMIN']);
        $project = $this->createProject('Existing', 'existing', 'en');
        $stored = $this->em->getRepository(\App\Entity\Project::class)->find($project->getId());
        $existingId = $stored->getI18n()->first()->getId();
        $this->em->clear();

        $payload = $this->projectPayload(['id' => $existingId]);
        $payload['i18n'][] = [
            'label' => 'Second',
            'slug' => 'second',
            'description' => 'Description',
            'shortDescription' => 'Short',
            'cvDescription' => 'Cv',
            'locale' => $this->locale('en')->getId(),
        ];
        $this->send('PUT', '/project/' . $project->getId() . '?locale=en', $payload, $token);

        $this->assertEnvelope(409, 'i18n.duplicate');
    }

    #[DataProvider('locales')]
    public function testMessageFollowsTheRequestedLocale(string $locale, string $expected): void
    {
        $this->client->request('GET', '/project/2000000000?locale=' . $locale);

        self::assertResponseStatusCodeSame(404);
        self::assertSame($expected, $this->json()['request']['msg']);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public static function locales(): iterable
    {
        yield 'fr' => ['fr', 'Ressource introuvable.'];
        yield 'en' => ['en', 'Resource not found.'];
        yield 'ko' => ['ko', '리소스를 찾을 수 없습니다.'];
    }
}
