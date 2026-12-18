<?php

namespace App\Tests\Functional;

use App\Entity\Curriculum;
use App\Entity\CurriculumI18n;
use App\Entity\Project;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class ProjectVisibilityTest extends DatabaseTestCase
{
    private function hide(Project $project): void
    {
        $this->em->getConnection()->executeStatement('UPDATE project SET is_hidden = true WHERE id = ' . (int) $project->getId());
    }

    private function createCurriculumWith(Project ...$projects): Curriculum
    {
        $curriculum = (new Curriculum())
            ->setFirstname('Example')
            ->setLastname('Person')
            ->setCity('Example city')
            ->setIsFreelance(false)
            ->setIsAvailable(true)
            ->setHasVisa(false);
        $translation = (new CurriculumI18n())
            ->setLabel('Example curriculum')
            ->setSlug('example-curriculum')
            ->setLocale($this->locale('en'));
        $curriculum->addI18n($translation);
        $this->em->persist($curriculum);
        $this->em->persist($translation);
        $this->em->flush();

        foreach ($projects as $project) {
            $this->em->getConnection()->executeStatement(
                'UPDATE project SET curriculum_id = ' . (int) $curriculum->getId() . ' WHERE id = ' . (int) $project->getId(),
            );
        }
        $this->em->clear();

        return $curriculum;
    }

    private function ids(array $entries): array
    {
        return array_map(static fn (array $entry): int => $entry['id'], $entries);
    }

    public function testHiddenProjectIsAbsentFromThePublicList(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hide($hidden);

        $this->client->request('GET', '/project/?locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([$visible->getId()], $this->ids($this->json()['data']));
    }

    public function testHiddenProjectDetailsIsNotFoundForThePublic(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hide($hidden);

        $this->client->request('GET', '/project/' . $hidden->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public function testAdministratorStillSeesHiddenProjects(): void
    {
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hide($hidden);
        $token = $this->createToken(['ROLE_ADMIN']);
        $server = ['HTTP_AUTHORIZATION' => 'Bearer ' . $token];

        $this->client->request('GET', '/project/?locale=en', server: $server);
        self::assertSame([$hidden->getId()], $this->ids($this->json()['data']));

        $this->client->request('GET', '/project/' . $hidden->getId() . '?locale=en', server: $server);
        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->json()['data']['isHidden']);
    }

    public function testEmbeddedProjectsOfACurriculumExcludeTheHiddenOnes(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hide($hidden);
        $curriculum = $this->createCurriculumWith($visible, $hidden);

        $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([$visible->getId()], $this->ids($this->json()['data']['project']));
    }

    public function testEmbeddedProjectsOfACurriculumIncludeTheHiddenOnesForAnAdministrator(): void
    {
        $visible = $this->createProject('Visible', 'visible', 'en');
        $hidden = $this->createProject('Hidden', 'hidden', 'en');
        $this->hide($hidden);
        $curriculum = $this->createCurriculumWith($visible, $hidden);
        $token = $this->createToken(['ROLE_ADMIN']);

        $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=en', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        $ids = $this->ids($this->json()['data']['project']);
        sort($ids);
        self::assertSame([$visible->getId(), $hidden->getId()], $ids);
    }
}
