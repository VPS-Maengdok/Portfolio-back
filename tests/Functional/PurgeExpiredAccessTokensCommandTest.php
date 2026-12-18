<?php

namespace App\Tests\Functional;

use App\Entity\AccessToken;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('database')]
final class PurgeExpiredAccessTokensCommandTest extends DatabaseTestCase
{
    public function testExpiredTokensAreDeletedAndValidOnesAreKept(): void
    {
        $this->createToken(['ROLE_ADMIN'], '-1 hour');
        $this->createToken(['ROLE_ADMIN'], '-1 month');
        $valid = $this->createToken(['ROLE_ADMIN'], '+1 day');

        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:access-token:purge'));
        $exitCode = $tester->execute([]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('2', $tester->getDisplay());
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM access_token'));
        self::assertNotNull($this->em->getRepository(AccessToken::class)->findByRawToken($valid));
    }
}
