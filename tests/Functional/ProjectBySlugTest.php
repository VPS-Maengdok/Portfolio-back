<?php

namespace App\Tests\Functional;

use App\Entity\Project;
use App\Entity\ProjectI18n;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class ProjectBySlugTest extends DatabaseTestCase
{
    private function createLocalizedProject(array $slugs, bool $hidden = false): Project
    {
        $project = (new Project())
            ->setIsHidden($hidden)
            ->setCreationDate(new \DateTimeImmutable('2024-01-02'));
        $this->em->persist($project);

        foreach ($slugs as $code => $slug) {
            $translation = (new ProjectI18n())
                ->setLabel('Label ' . $code)
                ->setSlug($slug)
                ->setLocale($this->locale($code));
            $project->addI18n($translation);
            $this->em->persist($translation);
        }

        $this->em->flush();
        $this->em->clear();

        return $project;
    }

    public function testBySlugReturnsTheDetailsWithTheAlternates(): void
    {
        $project = $this->createLocalizedProject(['fr' => 'mon-projet', 'en' => 'my-project', 'ko' => 'project-ko']);

        $this->client->request('GET', '/project/by-slug/my-project?locale=en');

        self::assertResponseStatusCodeSame(200);
        $data = $this->json()['data'];
        self::assertSame($project->getId(), $data['id']);
        self::assertSame('Label en', $data['i18n']['label']);
        self::assertArrayHasKey('caseStudy', $data);
        self::assertSame([
            ['locale' => 'en', 'slug' => 'my-project'],
            ['locale' => 'fr', 'slug' => 'mon-projet'],
            ['locale' => 'ko', 'slug' => 'project-ko'],
        ], $data['alternates']);
    }

    public function testBySlugOfAnotherLocaleIsNotFound(): void
    {
        $this->createLocalizedProject(['fr' => 'mon-projet', 'en' => 'my-project']);

        $this->client->request('GET', '/project/by-slug/mon-projet?locale=en');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public function testBySlugOfAnUnknownSlugIsNotFound(): void
    {
        $this->client->request('GET', '/project/by-slug/unknown?locale=en');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('error.not_found', $this->json()['request']['key']);
    }

    public function testBySlugOfAHiddenProjectIsNotFoundForThePublicButVisibleForAnAdministrator(): void
    {
        $this->createLocalizedProject(['en' => 'secret-project'], true);

        $this->client->request('GET', '/project/by-slug/secret-project?locale=en');
        self::assertResponseStatusCodeSame(404);

        $token = $this->createToken(['ROLE_ADMIN']);
        $this->client->request('GET', '/project/by-slug/secret-project?locale=en', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('secret-project', $this->json()['data']['alternates'][0]['slug']);
    }

    public function testDetailsByIdAlsoReturnsTheAlternates(): void
    {
        $project = $this->createLocalizedProject(['fr' => 'mon-projet', 'en' => 'my-project']);

        $this->client->request('GET', '/project/' . $project->getId() . '?locale=fr');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            ['locale' => 'en', 'slug' => 'my-project'],
            ['locale' => 'fr', 'slug' => 'mon-projet'],
        ], $this->json()['data']['alternates']);
    }

    public function testListDoesNotExposeTheAlternates(): void
    {
        $this->createLocalizedProject(['en' => 'my-project']);

        $this->client->request('GET', '/project/?locale=en');

        self::assertArrayNotHasKey('alternates', $this->json()['data'][0]);
    }

    public function testDuplicatedSlugWithAHiddenProjectResolvesToTheVisibleOneForThePublic(): void
    {
        $slug = 'shared-' . bin2hex(random_bytes(4));
        $hidden = $this->createLocalizedProject(['en' => $slug]);
        $this->hideProject($hidden);
        $visible = $this->createLocalizedProject(['en' => $slug]);

        $this->client->request('GET', '/project/by-slug/' . $slug . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertSame($visible->getId(), $this->json()['data']['id']);
    }

    public function testDuplicatedSlugResolvesToTheLowestIdForAnAdministrator(): void
    {
        $slug = 'shared-' . bin2hex(random_bytes(4));
        $hidden = $this->createLocalizedProject(['en' => $slug]);
        $this->hideProject($hidden);
        $this->createLocalizedProject(['en' => $slug]);

        $this->client->request('GET', '/project/by-slug/' . $slug . '?locale=en', server: $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertSame($hidden->getId(), $this->json()['data']['id']);
    }
}
