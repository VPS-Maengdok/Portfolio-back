<?php

namespace App\Tests\Functional;

use App\Entity\Company;
use App\Entity\Country;
use App\Entity\Curriculum;
use App\Entity\CurriculumI18n;
use App\Entity\Education;
use App\Entity\EducationI18n;
use App\Entity\Experience;
use App\Entity\ExperienceI18n;
use App\Entity\Project;
use App\Entity\ProjectI18n;
use App\Entity\School;
use App\Entity\Status;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class HiddenEmployerTest extends DatabaseTestCase
{
    private const COMPANY = 'Zorgblat Industries';
    private const SCHOOL = 'Quuxville Institute';
    private const SLUG = 'hidden-employer-project';

    private function seed(): array
    {
        $company = (new Company())->setLabel(self::COMPANY)->setUrl('https://zorgblat.example.test')->setCity('Zorgblat City');
        $school = (new School())->setLabel(self::SCHOOL)->setUrl('https://quuxville.example.test')->setCity('Quuxville City');
        $this->em->persist($company);
        $this->em->persist($school);

        $experience = (new Experience())
            ->setStartingDate(new \DateTimeImmutable('2020-01-01'))
            ->setIsCurrentWork(false)
            ->setIsCompanyVisible(false)
            ->setCompany($company);
        $project = (new Project())
            ->setIsHidden(false)
            ->setCreationDate(new \DateTimeImmutable('2024-01-02'))
            ->setIsCompanyVisible(false)
            ->setIsSchoolVisible(false)
            ->setCompany($company)
            ->setSchool($school);
        $this->em->persist($experience);
        $this->em->persist($project);

        foreach (['fr', 'en', 'ko'] as $code) {
            $experienceI18n = (new ExperienceI18n())->setLabel('Developer ' . $code)->setSlug('developer-' . $code)->setDescription('Built tools')->setCompanySector('web agency')->setLocale($this->locale($code));
            $experience->addI18n($experienceI18n);
            $this->em->persist($experienceI18n);
            $projectI18n = (new ProjectI18n())->setLabel('Project ' . $code)->setSlug(self::SLUG)->setShortDescription('Short')->setDescription('Long')->setCvDescription('Cv')->setCompanySector('web agency')->setLocale($this->locale($code));
            $project->addI18n($projectI18n);
            $this->em->persist($projectI18n);
        }

        $visibleSchool = (new School())->setLabel('Plainfield Academy')->setUrl('https://plainfield.example.test')->setCity('Plainfield City');
        $education = (new Education())->setStartingDate(new \DateTimeImmutable('2018-01-01'))->setSchool($visibleSchool);
        $this->em->persist($visibleSchool);
        $this->em->persist($education);

        foreach (['fr', 'en', 'ko'] as $code) {
            $educationI18n = (new EducationI18n())->setLabel('Course ' . $code)->setDiploma('Diploma')->setSlug('course-' . $code)->setLocale($this->locale($code));
            $education->addI18n($educationI18n);
            $this->em->persist($educationI18n);
        }

        $this->em->flush();
        $ids = ['company' => $company->getId(), 'school' => $school->getId(), 'experience' => $experience->getId(), 'project' => $project->getId()];
        $curriculum = $this->createCurriculumWith($project);
        $this->em->getConnection()->executeStatement('UPDATE experience SET curriculum_id = ' . (int) $curriculum->getId() . ' WHERE id = ' . $ids['experience']);
        $this->createLinkFor($this->em->getRepository(Project::class)->find($ids['project']), null, 'hidden-employer-link');
        $this->createLinkFor(null, $curriculum, 'hidden-employer-cv-link', false);
        $storedCurriculum = $this->em->getRepository(Curriculum::class)->find($curriculum->getId());
        foreach (['fr', 'ko'] as $code) {
            $curriculumI18n = (new CurriculumI18n())->setLabel('Curriculum ' . $code)->setSlug('curriculum-' . $code)->setLocale($this->locale($code));
            $storedCurriculum->addI18n($curriculumI18n);
            $this->em->persist($curriculumI18n);
        }
        $this->em->flush();
        $this->em->clear();

        $connection = $this->em->getConnection();
        $connection->executeStatement('DELETE FROM curriculum_i18n WHERE curriculum_id <> ' . (int) $curriculum->getId());
        $storedLocales = $connection->fetchFirstColumn('SELECT l.shortened FROM curriculum_i18n c INNER JOIN locale l ON l.id = c.locale_id WHERE c.curriculum_id = ' . (int) $curriculum->getId() . ' ORDER BY l.shortened');
        self::assertSame(['en', 'fr', 'ko'], $storedLocales);

        return $ids + ['curriculum' => $curriculum->getId()];
    }

    private function payload(array $overrides = [], array $i18n = []): string
    {
        return json_encode(array_merge([
            'startingDate' => '2020-01-01',
            'isCurrentWork' => false,
            'i18n' => [array_merge(['label' => 'Developer', 'slug' => 'developer', 'description' => 'Built tools', 'locale' => $this->locale('en')->getId()], $i18n)],
        ], $overrides), JSON_THROW_ON_ERROR);
    }

    private function projectPayload(int $status, array $overrides = [], array $i18n = []): string
    {
        return json_encode(array_merge([
            'creationDate' => '2024-05-01',
            'isHidden' => false,
            'status' => $status,
            'i18n' => [array_merge(['label' => 'Project', 'slug' => 'project', 'description' => 'Long', 'shortDescription' => 'Short', 'cvDescription' => 'Cv', 'locale' => $this->locale('en')->getId()], $i18n)],
        ], $overrides), JSON_THROW_ON_ERROR);
    }

    private function send(string $method, string $uri, string $content, array $headers): void
    {
        $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json'] + $headers, content: $content);
    }

    private function createStatus(): int
    {
        $status = new Status();
        $this->em->persist($status);
        $this->em->flush();
        $id = $status->getId();
        $this->em->clear();

        return $id;
    }

    public function testNoRouteEverSendsAHiddenEmployerOrSchoolNameToAnAnonymousCaller(): void
    {
        $ids = $this->seed();
        $snapshot = $this->snapshot();
        $routes = [
            '/experience/' => [200, 'Developer {code}'],
            '/experience/' . $ids['experience'] => [200, 'Developer {code}'],
            '/project/' => [200, 'Project {code}'],
            '/project/' . $ids['project'] => [200, 'Project {code}'],
            '/project/by-slug/' . self::SLUG => [200, 'Project {code}'],
            '/curriculum/first' => [200, ['Person', 'Developer {code}', 'Project {code}']],
            '/curriculum/' => [200, ['Person', 'Developer {code}', 'Project {code}']],
            '/curriculum/' . $ids['curriculum'] => [200, ['Person', 'Developer {code}', 'Project {code}']],
            '/education/' => [200, 'Course {code}'],
            '/skill/' => [200, []],
            '/skill-category/' => [200, []],
            '/work-type/' => [200, []],
            '/technology/' => [200, []],
            '/language/' => [200, []],
            '/country/' => [200, []],
            '/tag/' => [200, []],
            '/status/' => [200, []],
            '/company/' => [401, 'error.unauthorized'],
            '/company/' . $ids['company'] => [401, 'error.unauthorized'],
            '/school/' => [401, 'error.unauthorized'],
            '/school/' . $ids['school'] => [401, 'error.unauthorized'],
        ];
        $failures = [];

        foreach (['fr', 'en', 'ko'] as $code) {
            foreach ($routes as $route => [$expected, $present]) {
                array_push($failures, ...$this->probe($route . '?locale=' . $code, $expected, str_replace('{code}', $code, $present)));
            }
        }

        array_push($failures, ...$this->probe('/link/?locale=en', 200, ['hidden-employer-link', 'hidden-employer-cv-link']));
        array_push($failures, ...$this->probe('/link/search?label=hidden-employer-cv-link&locale=en', 200, 'hidden-employer-cv-link'));

        self::assertSame([], $failures, "Sweep deviations:\n" . implode("\n", $failures) . "\nDatabase state: " . $snapshot);
    }

    private function snapshot(): string
    {
        $connection = $this->em->getConnection();
        $curriculums = $connection->fetchAllAssociative('SELECT id FROM curriculum ORDER BY id');
        $translations = $connection->fetchAllAssociative('SELECT id, curriculum_id, locale_id FROM curriculum_i18n ORDER BY id');
        $locales = $connection->fetchAllAssociative('SELECT id, shortened FROM locale ORDER BY id');

        return json_encode([
            'curriculumCount' => count($curriculums),
            'curriculumIds' => array_column($curriculums, 'id'),
            'curriculumI18nCount' => count($translations),
            'curriculumI18n' => $translations,
            'localeCount' => count($locales),
            'locales' => $locales,
        ], JSON_THROW_ON_ERROR);
    }

    private function probe(string $uri, int $status, array|string $present): array
    {
        try {
            $this->client->request('GET', $uri);
        } catch (\Throwable $exception) {
            return [$uri . ' threw ' . $exception::class];
        }

        $obtained = $this->client->getResponse()->getStatusCode();
        $content = (string) $this->client->getResponse()->getContent();
        $problems = [];

        if ($obtained !== $status) {
            $problems[] = sprintf('%s status %d expected %d, body starts with %s', $uri, $obtained, $status, json_encode(mb_substr($content, 0, 10)));
        }

        foreach ((array) $present as $expectedText) {
            if (!str_contains($content, $expectedText)) {
                $problems[] = sprintf('%s lacks "%s"', $uri, $expectedText);
            }
        }

        foreach (['zorgblat', 'quuxville'] as $needle) {
            if (stripos($content, $needle) !== false) {
                $problems[] = sprintf('%s leaks "%s"', $uri, $needle);
            }
        }

        return $problems;
    }

    public function testPublicOutputCarriesTheFlagsAndTheGenericSector(): void
    {
        $ids = $this->seed();

        $this->client->request('GET', '/experience/' . $ids['experience'] . '?locale=en');
        $experience = $this->json()['data'];
        self::assertFalse($experience['isCompanyVisible']);
        self::assertNull($experience['company']);
        self::assertSame('web agency', $experience['i18n']['companySector']);

        $this->client->request('GET', '/project/' . $ids['project'] . '?locale=en');
        $project = $this->json()['data'];
        self::assertFalse($project['isCompanyVisible']);
        self::assertFalse($project['isSchoolVisible']);
        self::assertNull($project['company']);
        self::assertNull($project['school']);
        self::assertSame('web agency', $project['i18n']['companySector']);
    }

    public function testCompanyAndSchoolRoutesAreReservedToAdministrators(): void
    {
        $ids = $this->seed();
        $user = ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken(['ROLE_USER'])];
        $admin = $this->adminHeaders();

        foreach (['company' => self::COMPANY, 'school' => self::SCHOOL] as $kind => $name) {
            foreach (['/' . $kind . '/', '/' . $kind . '/' . $ids[$kind]] as $uri) {
                $this->client->request('GET', $uri);
                self::assertResponseStatusCodeSame(401, $uri);

                $this->client->request('GET', $uri, server: $user);
                self::assertResponseStatusCodeSame(403, $uri);

                $this->client->request('GET', $uri, server: $admin);
                self::assertResponseStatusCodeSame(200, $uri);
                self::assertStringContainsString($name, (string) $this->client->getResponse()->getContent(), $uri);
            }
        }
    }

    public function testFromFormIsReservedToAdministratorsAndReturnsTheRealCompany(): void
    {
        $ids = $this->seed();

        $this->client->request('GET', '/experience/' . $ids['experience'] . '?fromForm=true');
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/experience/' . $ids['experience'] . '?fromForm=true', server: $this->adminHeaders());
        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        self::assertFalse($data['isCompanyVisible']);
        self::assertSame(self::COMPANY, $data['company']['label']);

        $this->client->request('GET', '/project/' . $ids['project'] . '?fromForm=true', server: $this->adminHeaders());
        $data = $this->json()['data'];
        self::assertSame(self::COMPANY, $data['company']['label']);
        self::assertSame(self::SCHOOL, $data['school']['label']);
        self::assertFalse($data['isSchoolVisible']);
    }

    public function testExperienceWriteWithALeakedCompanyNameIsRefused(): void
    {
        $ids = $this->seed();
        $headers = $this->adminHeaders();
        $before = (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM experience');

        $this->send('POST', '/experience/', $this->payload(['company' => $ids['company'], 'isCompanyVisible' => false], ['description' => 'Worked at ZORGBLAT industries']), $headers);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('hidden_employer.company_name_leak', $this->json()['request']['key']);
        self::assertSame($before, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM experience'));
    }

    public function testExperienceWriteWithoutALeakKeepsTheRealCompanyForAdministrators(): void
    {
        $ids = $this->seed();

        $this->send('POST', '/experience/', $this->payload(['company' => $ids['company'], 'isCompanyVisible' => false], ['companySector' => 'web agency']), $this->adminHeaders());

        self::assertResponseStatusCodeSame(201);
        $data = $this->json()['data'];
        self::assertFalse($data['isCompanyVisible']);
        self::assertSame(self::COMPANY, $data['company']['label']);
        self::assertSame('web agency', $data['i18n'][0]['companySector']);
    }

    public function testExperienceUpdateWithALeakedNameIsRefusedAndKeepsTheStoredText(): void
    {
        $ids = $this->seed();
        $headers = $this->adminHeaders();
        $this->client->request('GET', '/experience/' . $ids['experience'] . '?fromForm=true', server: $headers);
        $existing = $this->json()['data']['i18n'][0];

        $this->send('PUT', '/experience/' . $ids['experience'], $this->payload(['company' => $ids['company']], ['id' => $existing['id'], 'locale' => $existing['locale'], 'description' => 'At zorgblat industries']), $headers);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('hidden_employer.company_name_leak', $this->json()['request']['key']);
        self::assertSame('Built tools', $this->em->getConnection()->fetchOne('SELECT description FROM experience_i18n WHERE id = ' . (int) $existing['id']));
    }

    public function testCompanyIsVisibleByDefaultOnCreation(): void
    {
        $ids = $this->seed();

        $this->send('POST', '/experience/', $this->payload(['company' => $ids['company']], ['description' => 'Worked at Zorgblat Industries']), $this->adminHeaders());

        self::assertResponseStatusCodeSame(201);
        self::assertTrue($this->json()['data']['isCompanyVisible']);
    }

    public function testProjectWriteWithALeakedCompanyOrSchoolNameIsRefused(): void
    {
        $ids = $this->seed();
        $status = $this->createStatus();
        $headers = $this->adminHeaders();

        $this->send('POST', '/project/', $this->projectPayload($status, ['company' => $ids['company'], 'isCompanyVisible' => false], ['slug' => 'made-for-zorgblat industries']), $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('hidden_employer.company_name_leak', $this->json()['request']['key']);

        $this->send('POST', '/project/', $this->projectPayload($status, ['school' => $ids['school'], 'isSchoolVisible' => false], ['description' => 'Final project at quuxville INSTITUTE']), $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('hidden_employer.school_name_leak', $this->json()['request']['key']);
    }

    public function testProjectWriteWithoutALeakReturnsTheRealNamesAndTheFlags(): void
    {
        $ids = $this->seed();

        $this->send('POST', '/project/', $this->projectPayload($this->createStatus(), ['company' => $ids['company'], 'school' => $ids['school'], 'isCompanyVisible' => false, 'isSchoolVisible' => false], ['companySector' => 'web agency']), $this->adminHeaders());

        self::assertResponseStatusCodeSame(201);
        $data = $this->json()['data'];
        self::assertFalse($data['isCompanyVisible']);
        self::assertFalse($data['isSchoolVisible']);
        self::assertSame(self::COMPANY, $data['company']['label']);
        self::assertSame(self::SCHOOL, $data['school']['label']);
    }

    private function linkPayload(int $project, array $overrides = [], array $i18n = []): string
    {
        return json_encode(array_merge([
            'icon' => 'globe',
            'isProject' => true,
            'url' => 'https://example.test/site',
            'repositoryUrl' => null,
            'project' => $project,
            'curriculum' => null,
            'i18n' => [array_merge(['label' => 'Site', 'locale' => $this->locale('en')->getId()], $i18n)],
        ], $overrides), JSON_THROW_ON_ERROR);
    }

    private function linkCount(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM link');
    }

    public function testLinkCreationWithAHiddenNameIsRefusedAndNothingIsPersisted(): void
    {
        $ids = $this->seed();
        $headers = $this->adminHeaders();
        $before = $this->linkCount();

        $this->send('POST', '/link/', $this->linkPayload($ids['project'], ['url' => 'https://example.test/ZORGBLAT industries']), $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('hidden_employer.company_name_leak', $this->json()['request']['key']);

        $this->send('POST', '/link/', $this->linkPayload($ids['project'], [], ['label' => 'Final project at quuxville institute']), $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('hidden_employer.school_name_leak', $this->json()['request']['key']);

        self::assertSame($before, $this->linkCount());
    }

    public function testNeutralLinkCreationIsAccepted(): void
    {
        $ids = $this->seed();

        $this->send('POST', '/link/', $this->linkPayload($ids['project']), $this->adminHeaders());

        self::assertResponseStatusCodeSame(201);
        self::assertSame($ids['project'], $this->json()['data']['project']);
    }

    public function testLinkUpdateWithAHiddenNameIsRefusedAndKeepsTheStoredUrl(): void
    {
        $ids = $this->seed();
        [$linkId, $i18nId] = $this->seededLink();
        $stored = $this->em->getConnection()->fetchOne('SELECT url FROM link WHERE id = ' . $linkId);

        $this->send('PUT', '/link/' . $linkId, $this->linkPayload($ids['project'], ['url' => 'https://zorgblat industries.example.test'], ['id' => $i18nId]), $this->adminHeaders());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('hidden_employer.company_name_leak', $this->json()['request']['key']);
        self::assertSame($stored, $this->em->getConnection()->fetchOne('SELECT url FROM link WHERE id = ' . $linkId));
    }

    private function curriculumPayload(array $ids, int $country, int $i18nId, ?string $freelanceName): string
    {
        $payload = [
            'firstname' => 'Example',
            'lastname' => 'Person',
            'city' => 'Example city',
            'isFreelance' => true,
            'freelanceCompanyName' => $freelanceName,
            'isAvailable' => true,
            'hasVisa' => false,
            'location' => $country,
            'experience' => [$ids['experience']],
            'project' => [$ids['project']],
            'i18n' => [['id' => $i18nId, 'label' => 'Example curriculum', 'slug' => 'example-curriculum', 'locale' => $this->locale('en')->getId()]],
        ];

        if ($freelanceName === null) {
            unset($payload['freelanceCompanyName']);
        }

        return json_encode($payload, JSON_THROW_ON_ERROR);
    }

    private function country(): int
    {
        $country = new Country();
        $this->em->persist($country);
        $this->em->flush();

        return $country->getId();
    }

    public function testFreelanceCompanyNameWithAHiddenNameIsRefusedAndKeepsTheStoredValue(): void
    {
        $ids = $this->seed();
        $country = $this->country();
        $i18nId = (int) $this->em->getConnection()->fetchOne('SELECT id FROM curriculum_i18n WHERE curriculum_id = ' . $ids['curriculum']);

        $this->send('PUT', '/curriculum/' . $ids['curriculum'], $this->curriculumPayload($ids, $country, $i18nId, 'My own studio'), $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertSame('My own studio', $this->em->getConnection()->fetchOne('SELECT freelance_company_name FROM curriculum WHERE id = ' . $ids['curriculum']));

        $this->send('PUT', '/curriculum/' . $ids['curriculum'], $this->curriculumPayload($ids, $country, $i18nId, 'Zorgblat Industries Studio'), $this->adminHeaders());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('hidden_employer.company_name_leak', $this->json()['request']['key']);
        self::assertSame('My own studio', $this->em->getConnection()->fetchOne('SELECT freelance_company_name FROM curriculum WHERE id = ' . $ids['curriculum']));

        $this->send('PUT', '/curriculum/' . $ids['curriculum'], $this->curriculumPayload($ids, $country, $i18nId, 'my school quuxville INSTITUTE'), $this->adminHeaders());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('hidden_employer.school_name_leak', $this->json()['request']['key']);
    }

    public function testNeutralFreelanceCompanyNameIsAccepted(): void
    {
        $ids = $this->seed();
        $i18nId = (int) $this->em->getConnection()->fetchOne('SELECT id FROM curriculum_i18n WHERE curriculum_id = ' . $ids['curriculum']);

        $this->send('PUT', '/curriculum/' . $ids['curriculum'], $this->curriculumPayload($ids, $this->country(), $i18nId, 'My own studio'), $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertSame('My own studio', $this->json()['data']['freelanceCompanyName']);
    }

    public function testPutWithoutFreelanceCompanyNameClearsTheStoredValue(): void
    {
        $ids = $this->seed();
        $country = $this->country();
        $i18nId = (int) $this->em->getConnection()->fetchOne('SELECT id FROM curriculum_i18n WHERE curriculum_id = ' . $ids['curriculum']);

        $this->send('PUT', '/curriculum/' . $ids['curriculum'], $this->curriculumPayload($ids, $country, $i18nId, 'My own studio'), $this->adminHeaders());
        self::assertResponseStatusCodeSame(200);

        $this->send('PUT', '/curriculum/' . $ids['curriculum'], $this->curriculumPayload($ids, $country, $i18nId, null), $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->json()['data']['freelanceCompanyName']);
        self::assertNull($this->em->getConnection()->fetchOne('SELECT freelance_company_name FROM curriculum WHERE id = ' . $ids['curriculum']));
    }

    public function testCreatingACurriculumWithoutFreelanceCompanyNameSucceedsWithNull(): void
    {
        $ids = $this->seed();
        $payload = json_decode($this->curriculumPayload($ids, $this->country(), 0, null), true, flags: JSON_THROW_ON_ERROR);
        $payload['i18n'] = [['label' => 'Created curriculum', 'slug' => 'created-curriculum', 'locale' => $this->locale('en')->getId()]];

        $this->send('POST', '/curriculum/', json_encode($payload, JSON_THROW_ON_ERROR), $this->adminHeaders());

        self::assertResponseStatusCodeSame(201);
        self::assertArrayHasKey('freelanceCompanyName', $this->json()['data']);
        self::assertNull($this->json()['data']['freelanceCompanyName']);
        self::assertNull($this->em->getConnection()->fetchOne('SELECT freelance_company_name FROM curriculum WHERE id = ' . $this->json()['data']['id']));
    }

    public function testBlankFreelanceCompanyNameIsStoredAsNull(): void
    {
        $ids = $this->seed();
        $i18nId = (int) $this->em->getConnection()->fetchOne('SELECT id FROM curriculum_i18n WHERE curriculum_id = ' . $ids['curriculum']);

        $this->send('PUT', '/curriculum/' . $ids['curriculum'], $this->curriculumPayload($ids, $this->country(), $i18nId, '   '), $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->json()['data']['freelanceCompanyName']);
        self::assertNull($this->em->getConnection()->fetchOne('SELECT freelance_company_name FROM curriculum WHERE id = ' . $ids['curriculum']));
    }

    private function otherHiddenProject(): int
    {
        $company = (new Company())->setLabel('Blorptex Labs')->setCity('Blorptex City');
        $project = (new Project())->setIsHidden(false)->setCreationDate(new \DateTimeImmutable('2024-02-02'))->setIsCompanyVisible(false)->setCompany($company);
        $this->em->persist($company);
        $this->em->persist($project);
        $translation = (new ProjectI18n())->setLabel('Other project')->setSlug('other-project')->setShortDescription('Short')->setLocale($this->locale('en'));
        $project->addI18n($translation);
        $this->em->persist($translation);
        $this->em->flush();
        $id = $project->getId();
        $this->em->clear();

        return $id;
    }

    private function seededLink(): array
    {
        $id = (int) $this->em->getConnection()->fetchOne('SELECT id FROM link WHERE project_id IS NOT NULL ORDER BY id DESC LIMIT 1');
        $i18nId = (int) $this->em->getConnection()->fetchOne('SELECT id FROM link_i18n WHERE link_id = ' . $id);

        return [$id, $i18nId];
    }

    public function testLinkUpdateCannotDetachTheProjectSoTheGuardStillApplies(): void
    {
        $this->seed();
        [$linkId, $i18nId] = $this->seededLink();
        $projectId = (int) $this->em->getConnection()->fetchOne('SELECT project_id FROM link WHERE id = ' . $linkId);

        $this->send('PUT', '/link/' . $linkId, $this->linkPayload(0, ['project' => null, 'url' => 'https://zorgblat industries.example.test'], ['id' => $i18nId]), $this->adminHeaders());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('hidden_employer.company_name_leak', $this->json()['request']['key']);
        self::assertSame($projectId, (int) $this->em->getConnection()->fetchOne('SELECT project_id FROM link WHERE id = ' . $linkId));
    }

    public function testLinkMovedToAnotherHiddenProjectIsRefusedWhenItsUrlNamesThatEmployer(): void
    {
        $ids = $this->seed();
        [$linkId, $i18nId] = $this->seededLink();
        $other = $this->otherHiddenProject();
        $storedUrl = $this->em->getConnection()->fetchOne('SELECT url FROM link WHERE id = ' . $linkId);

        $this->send('PUT', '/link/' . $linkId, $this->linkPayload($other, ['url' => 'https://example.test/BLORPTEX labs'], ['id' => $i18nId]), $this->adminHeaders());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('hidden_employer.company_name_leak', $this->json()['request']['key']);
        self::assertSame($ids['project'], (int) $this->em->getConnection()->fetchOne('SELECT project_id FROM link WHERE id = ' . $linkId));
        self::assertSame($storedUrl, $this->em->getConnection()->fetchOne('SELECT url FROM link WHERE id = ' . $linkId));
    }

    public function testLinkMovedToAnotherProjectWithANeutralUrlIsAccepted(): void
    {
        $this->seed();
        [$linkId, $i18nId] = $this->seededLink();
        $other = $this->otherHiddenProject();

        $this->send('PUT', '/link/' . $linkId, $this->linkPayload($other, [], ['id' => $i18nId]), $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertSame($other, (int) $this->em->getConnection()->fetchOne('SELECT project_id FROM link WHERE id = ' . $linkId));
    }
}
