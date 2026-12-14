<?php

namespace App\Tests\Functional;

use App\Entity\Locale;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class DatabaseConnectionTest extends DatabaseTestCase
{
    public function testHealthAnswersWhileTheDatabaseIsReachable(): void
    {
        $this->client->request('GET', '/health');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('ok', $this->json()['status']);
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT 1'));
    }

    public function testMigrationsSeedTheThreeLocales(): void
    {
        $shortened = array_map(
            static fn (Locale $locale): string => $locale->getShortened(),
            $this->em->getRepository(Locale::class)->findAll(),
        );
        sort($shortened);

        self::assertSame(['en', 'fr', 'ko'], $shortened);
    }

    public function testEachTestStartsWithoutProjectsBecauseTheTransactionIsRolledBack(): void
    {
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project'));

        $this->createProject('Isolation', 'isolation', 'en');

        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project'));
    }

    public function testIsolationHoldsForTheNextTest(): void
    {
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project'));
    }
}
