<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class ProjectVisibilityTest extends DatabaseTestCase
{
    private function ids(array $entries): array
    {
        return array_map(static fn (array $entry): int => $entry['id'], $entries);
    }

    public function testHiddenProjectIsAbsentFromThePublicList(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);

        $this->client->request('GET', '/project/?locale=en');

        self::assertResponseStatusCodeSame(200);
        $ids = $this->ids($this->json()['data']);
        self::assertContains($visible->getId(), $ids);
        self::assertNotContains($hidden->getId(), $ids);
    }

    public function testHiddenProjectDetailsIsNotFoundForThePublic(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);

        $this->client->request('GET', '/project/' . $hidden->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public function testAdministratorStillSeesHiddenProjects(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $server = $this->adminHeaders();

        $this->client->request('GET', '/project/?locale=en', server: $server);
        self::assertContains($hidden->getId(), $this->ids($this->json()['data']));

        $this->client->request('GET', '/project/' . $hidden->getId() . '?locale=en', server: $server);
        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->json()['data']['isHidden']);
    }

    public function testEmbeddedProjectsOfACurriculumExcludeTheHiddenOnes(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $curriculum = $this->createCurriculumWith($visible, $hidden);

        $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([$visible->getId()], $this->ids($this->json()['data']['project']));
    }

    public function testEmbeddedProjectsOfACurriculumIncludeTheHiddenOnesForAnAdministrator(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $curriculum = $this->createCurriculumWith($visible, $hidden);

        $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=en', server: $this->adminHeaders());

        $ids = $this->ids($this->json()['data']['project']);
        sort($ids);
        self::assertSame([$visible->getId(), $hidden->getId()], $ids);
    }

    public function testCurriculumListExcludesTheHiddenProjects(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $curriculum = $this->createCurriculumWith($visible, $hidden);

        $this->client->request('GET', '/curriculum/?locale=en');

        self::assertResponseStatusCodeSame(200);
        $entries = array_values(array_filter($this->json()['data'], static fn (array $entry): bool => $entry['id'] === $curriculum->getId()));
        self::assertCount(1, $entries);
        self::assertSame([$visible->getId()], $this->ids($entries[0]['project']));
    }

    public function testFirstCurriculumExcludesTheHiddenProjects(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hideProject($hidden);
        $curriculum = $this->createCurriculumWith($visible, $hidden);
        $this->em->getConnection()->executeStatement('DELETE FROM curriculum_i18n WHERE curriculum_id <> ' . (int) $curriculum->getId());

        $this->client->request('GET', '/curriculum/first?locale=en');

        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        self::assertSame($curriculum->getId(), $data['id']);
        self::assertSame([$visible->getId()], $this->ids($data['project']));
    }

    public function testEmbeddedProjectsUseTheCvFormat(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $curriculum = $this->createCurriculumWith($visible);

        $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        $project = $this->json()['data']['project'][0];
        self::assertArrayNotHasKey('hasCaseStudy', $project);
        self::assertArrayNotHasKey('caseStudy', $project);
        self::assertArrayHasKey('cvDescription', $project['i18n']);
    }
}
