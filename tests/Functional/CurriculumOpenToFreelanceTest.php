<?php

namespace App\Tests\Functional;

use App\Entity\Country;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class CurriculumOpenToFreelanceTest extends DatabaseTestCase
{
    private function stored(int $id): bool
    {
        return (bool) $this->em->getConnection()->fetchOne('SELECT is_open_to_freelance FROM curriculum WHERE id = ' . $id);
    }

    private function payload(int $id, array $override = []): string
    {
        $country = new Country();
        $this->em->persist($country);
        $this->em->flush();
        $i18nId = (int) $this->em->getConnection()->fetchOne('SELECT id FROM curriculum_i18n WHERE curriculum_id = ' . $id);

        return json_encode(array_merge([
            'firstname' => 'Example',
            'lastname' => 'Person',
            'city' => 'Example city',
            'isFreelance' => false,
            'freelanceCompanyName' => 'Example studio',
            'isAvailable' => true,
            'hasVisa' => false,
            'location' => $country->getId(),
            'i18n' => [['id' => $i18nId, 'label' => 'Example curriculum', 'slug' => 'example-curriculum', 'locale' => $this->locale('en')->getId()]],
        ], $override), JSON_THROW_ON_ERROR);
    }

    private function put(int $id, array $override = []): void
    {
        $this->client->request('PUT', '/curriculum/' . $id, server: array_merge(['CONTENT_TYPE' => 'application/json'], $this->adminHeaders()), content: $this->payload($id, $override));
    }

    public function testTheFlagDefaultsToFalseOnTheRoute(): void
    {
        $curriculum = $this->createCurriculumWith();

        $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertFalse($this->json()['data']['isOpenToFreelance']);
        self::assertFalse($this->stored($curriculum->getId()));
    }

    public function testTheStoredFlagIsReturnedWithoutTouchingIsFreelance(): void
    {
        $curriculum = $this->createCurriculumWith();
        $this->em->getConnection()->executeStatement('UPDATE curriculum SET is_open_to_freelance = true WHERE id = ' . (int) $curriculum->getId());

        $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=en');

        self::assertTrue($this->json()['data']['isOpenToFreelance']);
        self::assertFalse($this->json()['data']['isFreelance']);
        self::assertSame('permanent', $this->json()['data']['contractType']);
    }

    public function testAPutWithoutTheFieldKeepsTheStoredValue(): void
    {
        $curriculum = $this->createCurriculumWith();
        $id = $curriculum->getId();
        $this->em->getConnection()->executeStatement('UPDATE curriculum SET is_open_to_freelance = true WHERE id = ' . $id);

        $this->put($id);

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->json()['data']['isOpenToFreelance']);
        self::assertTrue($this->stored($id));
    }

    public function testAPutWithANullFieldKeepsTheStoredValue(): void
    {
        $curriculum = $this->createCurriculumWith();
        $id = $curriculum->getId();
        $this->em->getConnection()->executeStatement('UPDATE curriculum SET is_open_to_freelance = true WHERE id = ' . $id);

        $this->put($id, ['isOpenToFreelance' => null]);

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->stored($id));

        $this->client->request('GET', '/curriculum/' . $id . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->json()['data']['isOpenToFreelance']);
    }

    public function testAPutWithTheFieldChangesTheValueBothWays(): void
    {
        $curriculum = $this->createCurriculumWith();
        $id = $curriculum->getId();

        $this->put($id, ['isOpenToFreelance' => true]);
        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->json()['data']['isOpenToFreelance']);
        self::assertTrue($this->stored($id));

        $this->put($id, ['isOpenToFreelance' => false]);
        self::assertResponseStatusCodeSame(200);
        self::assertFalse($this->json()['data']['isOpenToFreelance']);
        self::assertFalse($this->stored($id));
    }

    public function testANonBooleanValueIsRefused(): void
    {
        $curriculum = $this->createCurriculumWith();

        $this->put($curriculum->getId(), ['isOpenToFreelance' => 'yes']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
        self::assertSame('isOpenToFreelance', $this->json()['data']['violations'][0]['path']);
        self::assertArrayNotHasKey('key', $this->json()['data']['violations'][0]);
        self::assertFalse($this->stored($curriculum->getId()));
    }
}
