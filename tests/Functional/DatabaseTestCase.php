<?php

namespace App\Tests\Functional;

use App\Entity\AccessToken;
use App\Entity\Locale;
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

    protected function json(): array
    {
        return json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
