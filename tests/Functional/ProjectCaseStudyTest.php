<?php

namespace App\Tests\Functional;

use App\Entity\Curriculum;
use App\Entity\Project;
use App\Entity\ProjectI18n;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class ProjectCaseStudyTest extends DatabaseTestCase
{
    private function createCaseStudyProject(?int $durationWeeks, array $fr, array $en = []): Project
    {
        $project = (new Project())
            ->setIsHidden(false)
            ->setCreationDate(new \DateTimeImmutable('2024-01-02'))
            ->setDurationWeeks($durationWeeks);
        $this->em->persist($project);

        foreach (['fr' => $fr, 'en' => $en] as $code => $fields) {
            if ($fields === [] && $code === 'en') {
                continue;
            }
            $translation = (new ProjectI18n())
                ->setLabel('Case ' . $code)
                ->setSlug('case-' . $code)
                ->setLocale($this->locale($code))
                ->setProblem($fields['problem'] ?? null)
                ->setSolution($fields['solution'] ?? null)
                ->setResult($fields['result'] ?? null)
                ->setRole($fields['role'] ?? null);
            $project->addI18n($translation);
            $this->em->persist($translation);
        }

        $this->em->flush();
        $this->em->clear();

        return $project;
    }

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

    private function adminPayload(array $overrides = []): string
    {
        $i18n = array_merge([
            'label' => 'Quote tool',
            'slug' => 'quote-tool',
            'description' => 'Description',
            'shortDescription' => 'Short',
            'cvDescription' => 'Cv',
            'locale' => $this->locale('en')->getId(),
        ], $overrides['i18n'] ?? []);
        unset($overrides['i18n']);

        return json_encode(array_merge([
            'creationDate' => '2024-05-01',
            'isHidden' => false,
            'status' => 1,
            'i18n' => [$i18n],
        ], $overrides), JSON_THROW_ON_ERROR);
    }

    private function send(string $method, string $uri, string $content, string $token): void
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ], content: $content);
    }

    public function testCaseStudyIsNullWhenNothingIsFilled(): void
    {
        $project = $this->createCaseStudyProject(null, []);

        $this->client->request('GET', '/project/' . $project->getId() . '?locale=fr');

        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        self::assertArrayHasKey('caseStudy', $data);
        self::assertNull($data['caseStudy']);
    }

    public function testCaseStudyIsReturnedInTheRequestedLocale(): void
    {
        $project = $this->createCaseStudyProject(
            12,
            ['problem' => 'Probleme', 'solution' => 'Solution fr', 'result' => 'Resultat', 'role' => 'Developpeur'],
            ['problem' => 'Problem', 'role' => 'Developer'],
        );

        $this->client->request('GET', '/project/' . $project->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            'durationWeeks' => 12,
            'problem' => 'Problem',
            'solution' => null,
            'result' => null,
            'role' => 'Developer',
        ], $this->json()['data']['caseStudy']);
    }

    public function testDurationAloneSetsHasCaseStudy(): void
    {
        $project = $this->createCaseStudyProject(6, []);

        $this->client->request('GET', '/project/?locale=fr');

        self::assertResponseStatusCodeSame(200);
        $entries = array_values(array_filter($this->json()['data'], static fn (array $e): bool => $e['id'] === $project->getId()));
        self::assertTrue($entries[0]['hasCaseStudy']);
        self::assertArrayNotHasKey('caseStudy', $entries[0]);
    }

    public function testListExposesTheBooleanInsteadOfTheCaseStudy(): void
    {
        $project = $this->createCaseStudyProject(3, ['result' => 'Resultat']);

        $this->client->request('GET', '/project/?locale=fr');

        $entries = array_values(array_filter($this->json()['data'], static fn (array $e): bool => $e['id'] === $project->getId()));
        self::assertTrue($entries[0]['hasCaseStudy']);
        self::assertArrayNotHasKey('caseStudy', $entries[0]);
    }

    public function testListReportsAnEmptyCaseStudyAsFalse(): void
    {
        $project = $this->createCaseStudyProject(null, []);

        $this->client->request('GET', '/project/?locale=fr');

        $entries = array_values(array_filter($this->json()['data'], static fn (array $e): bool => $e['id'] === $project->getId()));
        self::assertFalse($entries[0]['hasCaseStudy']);
    }

    public function testZeroDurationAndBlankTextsGiveNoCaseStudyOnDetailsAndList(): void
    {
        $project = $this->createCaseStudyProject(0, ['problem' => '   ', 'solution' => '', 'role' => ' ']);

        $this->client->request('GET', '/project/' . $project->getId() . '?locale=fr');

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->json()['data']['caseStudy']);

        $this->client->request('GET', '/project/?locale=fr');

        $entries = array_values(array_filter($this->json()['data'], static fn (array $e): bool => $e['id'] === $project->getId()));
        self::assertFalse($entries[0]['hasCaseStudy']);
    }

    public function testPositiveDurationWithoutTextGivesACaseStudyObject(): void
    {
        $project = $this->createCaseStudyProject(3, []);

        $this->client->request('GET', '/project/' . $project->getId() . '?locale=fr');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $this->json()['data']['caseStudy']['durationWeeks']);
    }

    public function testAdminCreateStoresAndReturnsEveryCaseStudyField(): void
    {
        $this->createCurriculum();
        $token = $this->createToken(['ROLE_ADMIN']);

        $this->send('POST', '/project/?locale=en', $this->adminPayload([
            'durationWeeks' => 8,
            'i18n' => ['problem' => '  Problem  ', 'solution' => 'Solution', 'result' => '', 'role' => 'Lead'],
        ]), $token);

        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        self::assertSame(8, $data['durationWeeks']);
        self::assertSame('Problem', $data['i18n'][0]['problem']);
        self::assertSame('Solution', $data['i18n'][0]['solution']);
        self::assertNull($data['i18n'][0]['result']);
        self::assertSame('Lead', $data['i18n'][0]['role']);

        $stored = $this->em->getRepository(Project::class)->find($data['id']);
        self::assertSame(8, $stored->getDurationWeeks());
    }

    public function testAdminUpdateCanClearTheCaseStudy(): void
    {
        $this->createCurriculum();
        $token = $this->createToken(['ROLE_ADMIN']);
        $project = $this->createCaseStudyProject(5, ['problem' => 'Probleme']);
        $this->send('GET', '/project/' . $project->getId() . '?fromForm=true', '', $token);
        $existing = $this->json()['data']['i18n'][0];

        $this->send('PUT', '/project/' . $project->getId(), $this->adminPayload([
            'i18n' => ['id' => $existing['id'], 'locale' => $this->locale('fr')->getId()],
        ]), $token);

        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        self::assertNull($data['durationWeeks']);
        self::assertNull($data['i18n'][0]['problem']);
    }

    public function testAdminCreateRejectsAnInvalidDuration(): void
    {
        $token = $this->createToken(['ROLE_ADMIN']);

        $this->send('POST', '/project/?locale=en', $this->adminPayload(['durationWeeks' => 0]), $token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
    }

    public function testAdminCreateRejectsATooLongRole(): void
    {
        $token = $this->createToken(['ROLE_ADMIN']);

        $this->send('POST', '/project/?locale=en', $this->adminPayload(['i18n' => ['role' => str_repeat('a', 256)]]), $token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
    }

    public function testCaseStudyIsReturnedInKorean(): void
    {
        $project = (new Project())
            ->setIsHidden(false)
            ->setCreationDate(new \DateTimeImmutable('2024-01-02'))
            ->setDurationWeeks(1);
        $this->em->persist($project);
        $translation = (new ProjectI18n())
            ->setLabel('Case ko')
            ->setSlug('case-ko')
            ->setLocale($this->locale('ko'))
            ->setRole('개발자');
        $project->addI18n($translation);
        $this->em->persist($translation);
        $this->em->flush();
        $this->em->clear();

        $this->client->request('GET', '/project/' . $project->getId() . '?locale=ko');

        self::assertResponseStatusCodeSame(200);
        $caseStudy = $this->json()['data']['caseStudy'];
        self::assertSame('개발자', $caseStudy['role']);
        self::assertSame(1, $caseStudy['durationWeeks']);
    }

    public function testAdminCreateRejectsADurationOfTheWrongType(): void
    {
        $token = $this->createToken(['ROLE_ADMIN']);

        foreach (['abc', 1.5] as $duration) {
            $this->send('POST', '/project/?locale=en', $this->adminPayload(['durationWeeks' => $duration]), $token);

            self::assertResponseStatusCodeSame(422);
            self::assertSame('error.validation_failed', $this->json()['request']['key']);
        }
    }
}
