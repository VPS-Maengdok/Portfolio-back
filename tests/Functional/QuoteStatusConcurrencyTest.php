<?php

namespace App\Tests\Functional;

use App\Entity\Quote;
use App\Enum\QuoteStatus;
use App\Enum\QuoteType;
use App\Repository\QuoteRepository;
use App\Service\Quote\QuoteAdministrationService;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

#[Group('database')]
final class QuoteStatusConcurrencyTest extends KernelTestCase
{
    private EntityManagerInterface $first;
    private EntityManager $second;
    private string $reference;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->first = static::getContainer()->get(EntityManagerInterface::class);
        self::assertStringEndsWith('_test', (string) $this->first->getConnection()->fetchOne('SELECT current_database()'), 'Concurrency tests must never run on a non test database');

        $this->second = new EntityManager(DriverManager::getConnection($this->first->getConnection()->getParams()), $this->first->getConfiguration());

        $quote = new Quote(QuoteType::Question, 'Example Name', 'example@example.com', 'Example message', 'en', 'example-v1', new \DateTimeImmutable('2026-01-01T00:00:00+00:00'));
        $this->first->persist($quote);
        $this->first->flush();
        $this->first->clear();
        $this->reference = $quote->getReference();
    }

    protected function tearDown(): void
    {
        $this->first->getConnection()->executeStatement('DELETE FROM quote WHERE reference = ?', [$this->reference]);
        $this->second->getConnection()->close();
        parent::tearDown();
    }

    private function repositoryFor(EntityManagerInterface $em): QuoteRepository
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        return new QuoteRepository($registry);
    }

    private function service(EntityManagerInterface $em): QuoteAdministrationService
    {
        return new QuoteAdministrationService($em, $this->repositoryFor($em), new MockClock('2026-03-15 10:00:00 UTC'));
    }

    private function load(EntityManagerInterface $em): Quote
    {
        return $em->createQueryBuilder()->select('q')->from(Quote::class, 'q')->where('q.reference = :reference')->setParameter('reference', $this->reference)->getQuery()->getOneOrNullResult();
    }

    public function testASecondConnectionRereadsTheCommittedStatusAndGetsAConflict(): void
    {
        $staleOnSecond = $this->load($this->second);
        self::assertSame(QuoteStatus::New, $staleOnSecond->getStatus());

        $this->service($this->first)->changeStatus($this->load($this->first), QuoteStatus::InProgress);

        try {
            $this->service($this->second)->changeStatus($staleOnSecond, QuoteStatus::InProgress);
            self::fail('The second change must see the committed status');
        } catch (ConflictHttpException $caught) {
            self::assertSame('quote.status.transition_invalid', $caught->getMessage());
        }
        self::assertSame('in_progress', $this->first->getConnection()->fetchOne('SELECT status FROM quote WHERE reference = ?', [$this->reference]));
    }

    public function testASecondConnectionAppliesAValidTransitionFromTheFreshStatus(): void
    {
        $staleOnSecond = $this->load($this->second);

        $this->service($this->first)->changeStatus($this->load($this->first), QuoteStatus::InProgress);
        $changed = $this->service($this->second)->changeStatus($staleOnSecond, QuoteStatus::Replied);

        self::assertSame(QuoteStatus::Replied, $changed->getStatus());
        self::assertSame('replied', $this->first->getConnection()->fetchOne('SELECT status FROM quote WHERE reference = ?', [$this->reference]));
    }

    public function testTheRowStaysLockedWhileAChangeIsInProgress(): void
    {
        $quote = $this->load($this->first);
        $connection = $this->first->getConnection();
        $connection->beginTransaction();
        $this->first->refresh($quote, LockMode::PESSIMISTIC_WRITE);

        $this->second->getConnection()->executeStatement("SET lock_timeout = '200ms'");
        try {
            $this->second->getConnection()->fetchOne('SELECT id FROM quote WHERE reference = ? FOR UPDATE', [$this->reference]);
            self::fail('The row must be locked by the first transaction');
        } catch (DBALException $caught) {
            self::assertNotNull($caught);
        } finally {
            $connection->rollBack();
        }
    }
}
