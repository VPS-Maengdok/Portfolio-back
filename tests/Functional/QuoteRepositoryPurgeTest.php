<?php

namespace App\Tests\Functional;

use App\Entity\Quote;
use App\Enum\QuoteType;
use App\Repository\QuoteRepository;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class QuoteRepositoryPurgeTest extends DatabaseTestCase
{
    private function quote(string $email, string $lastExchange): Quote
    {
        $quote = new Quote(QuoteType::Question, 'Example Name', $email, 'Example message', 'en', 'example-v1', new \DateTimeImmutable($lastExchange));
        $this->em->persist($quote);
        $this->em->flush();

        return $quote;
    }

    private function repository(): QuoteRepository
    {
        return static::getContainer()->get(QuoteRepository::class);
    }

    private function quoteCount(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM quote');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->em->getConnection()->executeStatement('DELETE FROM quote');
    }

    public function testAQuoteRevivedAfterTheSelectionIsNeverDeleted(): void
    {
        $now = new \DateTimeImmutable('2026-12-31T12:00:00+00:00');
        $revived = $this->quote('first@example.com', '2024-01-01T00:00:00+00:00');
        $expired = $this->quote('second@example.com', '2024-01-01T00:00:00+00:00');
        $ids = $this->repository()->findPurgeableIds($now, 10);
        self::assertCount(2, $ids);

        $this->em->getConnection()->executeStatement(
            'UPDATE quote SET last_exchange_at = ?, purge_after = ? WHERE id = ?',
            ['2026-12-31 11:00:00', '2028-12-31 11:00:00', $revived->getId()],
        );

        $deleted = $this->repository()->deleteExpiredByIds($ids, $now);

        self::assertSame(1, $deleted);
        self::assertSame([$revived->getId()], array_map('intval', $this->em->getConnection()->fetchFirstColumn('SELECT id FROM quote')));
        self::assertNotNull($expired->getId());
    }

    public function testThePurgeBoundaryIsStrict(): void
    {
        $now = new \DateTimeImmutable('2026-12-31T12:00:00+00:00');
        $equal = $this->quote('equal@example.com', '2024-12-31T12:00:00+00:00');
        $past = $this->quote('past@example.com', '2024-12-31T11:59:59+00:00');
        $future = $this->quote('future@example.com', '2024-12-31T12:00:01+00:00');

        self::assertSame($now->format('c'), $equal->getPurgeAfter()->format('c'));
        self::assertSame(1, $this->repository()->countPurgeable($now));
        self::assertSame([$past->getId()], $this->repository()->findPurgeableIds($now, 10));
        self::assertSame(0, $this->repository()->deleteExpiredByIds([$equal->getId(), $future->getId()], $now));
        self::assertSame(1, $this->repository()->deleteExpiredByIds([$past->getId()], $now));
        self::assertSame(2, $this->quoteCount());
    }
}
