<?php

namespace App\Tests\Functional;

use App\Entity\AccessToken;
use App\Entity\Curriculum;
use App\Entity\CurriculumI18n;
use App\Entity\Link;
use App\Entity\LinkI18n;
use App\Entity\Locale;
use App\Entity\Picture;
use App\Entity\Project;
use App\Entity\ProjectI18n;
use App\Entity\User;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class DatabaseTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->client->setServerParameter('REMOTE_ADDR', sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254)));
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $connection = $this->em->getConnection();
        self::assertInstanceOf(PostgreSQLPlatform::class, $connection->getDatabasePlatform());
        self::assertStringEndsWith('_test', (string) $connection->fetchOne('SELECT current_database()'), 'Functional tests must never run on a non test database');

        $connection->beginTransaction();
        $connection->executeStatement('DELETE FROM access_token');
    }

    protected function tearDown(): void
    {
        $connection = $this->em->getConnection();
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        $this->em->clear();

        parent::tearDown();
    }

    protected function locale(string $shortened): Locale
    {
        $locale = $this->em->getRepository(Locale::class)->findOneBy(['shortened' => $shortened]);
        self::assertNotNull($locale, "The migrations must seed the {$shortened} locale");

        return $locale;
    }

    protected function createProject(string $label, string $slug, string ...$localeCodes): Project
    {
        $project = (new Project())
            ->setIsHidden(false)
            ->setCreationDate(new \DateTimeImmutable('2024-01-02'));
        $this->em->persist($project);

        foreach ($localeCodes as $code) {
            $translation = (new ProjectI18n())
                ->setLabel($label . ' ' . $code)
                ->setSlug($slug)
                ->setShortDescription('Short description ' . $code)
                ->setLocale($this->locale($code));
            $project->addI18n($translation);
            $this->em->persist($translation);
        }

        $this->em->flush();
        $this->em->clear();

        return $project;
    }

    protected function createToken(array $roles, string $lifetime = '+1 day'): string
    {
        $user = (new User())
            ->setFirstname('Example')
            ->setLastname('User')
            ->setEmail('user-' . bin2hex(random_bytes(6)) . '@example.test')
            ->setPassword('not-a-real-hash')
            ->setRoles($roles);
        $rawToken = bin2hex(random_bytes(32));
        $token = (new AccessToken())
            ->setTokenHash(AccessToken::hash($rawToken))
            ->setUser($user)
            ->setExpiresAt((new \DateTimeImmutable())->modify($lifetime));
        $this->em->persist($user);
        $this->em->persist($token);
        $this->em->flush();
        $this->em->clear();

        return $rawToken;
    }

    protected function hideProject(Project $project): void
    {
        $this->em->getConnection()->executeStatement('UPDATE project SET is_hidden = true WHERE id = ' . (int) $project->getId());
    }

    protected function createCurriculumWith(Project ...$projects): Curriculum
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

    protected function createLinkFor(?Project $project, ?Curriculum $curriculum, string $label, ?bool $isProject = null): Link
    {
        $link = (new Link())
            ->setIsProject($isProject ?? $project !== null)
            ->setUrl('https://example.test/' . $label)
            ->setRepositoryUrl('https://example.test/repository/' . $label);
        $translation = (new LinkI18n())->setLabel($label)->setLocale($this->locale('en'));
        $link->addI18n($translation);
        $this->em->persist($link);
        $this->em->persist($translation);
        $this->em->flush();

        if ($project !== null) {
            $this->em->getConnection()->executeStatement('UPDATE link SET project_id = ' . (int) $project->getId() . ' WHERE id = ' . (int) $link->getId());
        }
        if ($curriculum !== null) {
            $this->em->getConnection()->executeStatement('UPDATE link SET curriculum_id = ' . (int) $curriculum->getId() . ' WHERE id = ' . (int) $link->getId());
        }
        $this->em->clear();

        return $link;
    }

    protected function createPictureFor(?Project $project, string $label): Picture
    {
        $picture = (new Picture())
            ->setLabel($label)
            ->setSlug($label . '-' . bin2hex(random_bytes(4)))
            ->setPath('/uploads/' . $label . '.png')
            ->setMimeType('image/png')
            ->setBytesSize(10)
            ->setWidth(1)
            ->setHeight(1)
            ->setSha256(bin2hex(random_bytes(32)));
        $this->em->persist($picture);
        $this->em->flush();

        if ($project !== null) {
            $this->em->getConnection()->executeStatement('UPDATE picture SET project_id = ' . (int) $project->getId() . ' WHERE id = ' . (int) $picture->getId());
        }
        $this->em->clear();

        return $picture;
    }

    protected function adminHeaders(): array
    {
        return ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken(['ROLE_ADMIN'])];
    }

    protected function json(): array
    {
        return json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
