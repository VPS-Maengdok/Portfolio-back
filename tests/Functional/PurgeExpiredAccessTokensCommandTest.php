<?php

namespace App\Tests\Functional;

use App\Entity\AccessToken;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('database')]
final class PurgeExpiredAccessTokensCommandTest extends DatabaseTestCase
{
    public function testExpiredTokensAreDeletedAndValidOnesAreKept(): void
    {
        $expiredOne = $this->createToken(['ROLE_ADMIN'], '-1 hour');
        $expiredTwo = $this->createToken(['ROLE_ADMIN'], '-1 month');
        $valid = $this->createToken(['ROLE_ADMIN'], '+1 day');

        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:access-token:purge'));
        $exitCode = $tester->execute([]);

        $expected = static::getContainer()->get(TranslatorInterface::class)->trans('command.access_token_purge.done', ['%count%' => 2]);
        self::assertSame(0, $exitCode);
        self::assertSame('[OK] ' . $expected, trim(preg_replace('/\s+/', ' ', $tester->getDisplay())));

        $repository = $this->em->getRepository(AccessToken::class);
        self::assertNull($repository->findByRawToken($expiredOne));
        self::assertNull($repository->findByRawToken($expiredTwo));
        self::assertNotNull($repository->findByRawToken($valid));
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM access_token'));
    }
}
