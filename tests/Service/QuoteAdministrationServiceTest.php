<?php

namespace App\Tests\Service;

use App\Entity\Quote;
use App\Enum\QuoteStatus;
use App\Enum\QuoteType;
use App\Repository\QuoteRepository;
use App\Service\Quote\QuoteAdministrationService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class QuoteAdministrationServiceTest extends TestCase
{
    private Connection&MockObject $connection;
    private QuoteRepository&MockObject $repository;
    private ?int $lock = 1;
    private array $calls = [];
    private LoggerInterface&MockObject $logger;
    private EntityManagerInterface&MockObject $em;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(Connection::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->em->method('getConnection')->willReturn($this->connection);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->repository = $this->createMock(QuoteRepository::class);
        $this->repository->method('lockById')->willReturnCallback(function (): ?int {
            $this->calls[] = 'lock';

            return $this->lock;
        });
    }

    private function service(string $now = '2026-03-15 10:00:00 UTC'): QuoteAdministrationService
    {
        return new QuoteAdministrationService($this->em, $this->repository, new MockClock($now), $this->logger);
    }

    private function quote(QuoteStatus $status = QuoteStatus::New): Quote
    {
        return (new Quote(QuoteType::Question, 'Example Name', 'example@example.com', 'Example message', 'en', 'example-v1', new \DateTimeImmutable('2026-01-01T00:00:00+00:00')))->setStatus($status);
    }

    public function testAWriteFailureRollsBackWithoutCommitAndRethrowsTheOriginalException(): void
    {
        $failure = new \RuntimeException('write failed');
        $this->connection->expects(self::once())->method('beginTransaction');
        $this->connection->expects(self::never())->method('commit');
        $this->connection->expects(self::once())->method('rollBack');
        $this->em->expects(self::once())->method('refresh')->with(self::isInstanceOf(Quote::class));
        $this->em->method('flush')->willThrowException($failure);

        try {
            $this->service()->changeStatus($this->quote(), QuoteStatus::InProgress);
            self::fail('The write failure must be rethrown');
        } catch (\RuntimeException $caught) {
            self::assertSame($failure, $caught);
        }
    }

    public function testAFailingRollbackNeverMasksTheOriginalException(): void
    {
        $failure = new \RuntimeException('write failed');
        $this->connection->method('rollBack')->willThrowException(new \LogicException('rollback failed'));
        $this->em->method('flush')->willThrowException($failure);

        try {
            $this->service()->changeStatus($this->quote(), QuoteStatus::InProgress);
            self::fail('The write failure must be rethrown');
        } catch (\Throwable $caught) {
            self::assertSame($failure, $caught);
        }
    }

    public function testAFailingRollbackNeverMasksTheConflict(): void
    {
        $this->connection->expects(self::never())->method('commit');
        $this->connection->method('rollBack')->willThrowException(new \LogicException('rollback failed'));

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('quote.status.transition_invalid');

        $this->service()->changeStatus($this->quote(), QuoteStatus::Accepted);
    }

    public function testAFailingCommitIsRolledBackAndRethrown(): void
    {
        $failure = new \RuntimeException('commit failed');
        $this->connection->method('commit')->willThrowException($failure);
        $this->connection->expects(self::once())->method('rollBack');

        try {
            $this->service()->changeStatus($this->quote(), QuoteStatus::InProgress);
            self::fail('The commit failure must be rethrown');
        } catch (\RuntimeException $caught) {
            self::assertSame($failure, $caught);
        }
    }

    public function testAValidChangeFollowsTheExactSequenceBeginLockRefreshFlushCommit(): void
    {
        $this->connection->method('beginTransaction')->willReturnCallback(function (): void {
            $this->calls[] = 'begin';
        });
        $this->em->method('refresh')->willReturnCallback(function (): void {
            $this->calls[] = 'refresh';
        });
        $this->em->method('flush')->willReturnCallback(function (): void {
            $this->calls[] = 'flush';
        });
        $this->connection->method('commit')->willReturnCallback(function (): void {
            $this->calls[] = 'commit';
        });
        $this->connection->expects(self::never())->method('rollBack');

        $quote = $this->service()->changeStatus($this->quote(), QuoteStatus::InProgress);

        self::assertSame(['begin', 'lock', 'refresh', 'flush', 'commit'], $this->calls);
        self::assertSame(QuoteStatus::InProgress, $quote->getStatus());
    }

    public function testAConflictStopsAfterTheRefreshWithoutFlushNorCommit(): void
    {
        $this->connection->method('beginTransaction')->willReturnCallback(function (): void {
            $this->calls[] = 'begin';
        });
        $this->em->method('refresh')->willReturnCallback(function (): void {
            $this->calls[] = 'refresh';
        });
        $this->connection->method('rollBack')->willReturnCallback(function (): void {
            $this->calls[] = 'rollback';
        });
        $this->em->expects(self::never())->method('flush');
        $this->connection->expects(self::never())->method('commit');

        try {
            $this->service()->changeStatus($this->quote(), QuoteStatus::Accepted);
            self::fail('The transition must be refused');
        } catch (ConflictHttpException) {
            self::assertSame(['begin', 'lock', 'refresh', 'rollback'], $this->calls);
        }
    }

    public function testAQuoteDeletedBeforeTheLockIsANotFound(): void
    {
        $this->lock = null;
        $this->em->expects(self::once())->method('detach');
        $this->em->expects(self::never())->method('refresh');
        $this->connection->expects(self::once())->method('rollBack');
        $this->connection->expects(self::never())->method('commit');
        $this->em->expects(self::never())->method('flush');

        try {
            $this->service()->changeStatus($this->quote(), QuoteStatus::InProgress);
            self::fail('A deleted quote must be a not found');
        } catch (NotFoundHttpException $caught) {
            self::assertSame('quote.not_found', $caught->getMessage());
        }
    }

    public function testAnExchangeUsesTheFixedClockInUtcAndExactlyTwentyFourMonths(): void
    {
        $quote = $this->service('2026-03-15 11:00:00 Europe/Paris')->changeStatus($this->quote(QuoteStatus::InProgress), QuoteStatus::Replied);

        self::assertSame('2026-03-15T10:00:00+00:00', $quote->getLastExchangeAt()->format(\DateTimeInterface::ATOM));
        self::assertSame('2028-03-15T10:00:00+00:00', $quote->getPurgeAfter()->format(\DateTimeInterface::ATOM));
        self::assertSame('UTC', $quote->getLastExchangeAt()->getTimezone()->getName());
        self::assertSame('2026-01-01T00:00:00+00:00', $quote->getCreatedAt()->format(\DateTimeInterface::ATOM));
    }

    public function testInProgressKeepsBothDates(): void
    {
        $quote = $this->service()->changeStatus($this->quote(), QuoteStatus::InProgress);

        self::assertSame('2026-01-01T00:00:00+00:00', $quote->getLastExchangeAt()->format(\DateTimeInterface::ATOM));
        self::assertSame('2028-01-01T00:00:00+00:00', $quote->getPurgeAfter()->format(\DateTimeInterface::ATOM));
    }

    public function testTheLastExchangeOnTheLeapDayGivesTheFirstOfMarchTwoYearsLater(): void
    {
        $quote = $this->service('2028-02-29 10:00:00 UTC')->changeStatus($this->quote(QuoteStatus::InProgress), QuoteStatus::Accepted);

        self::assertSame('2028-02-29T10:00:00+00:00', $quote->getLastExchangeAt()->format(\DateTimeInterface::ATOM));
        self::assertSame('2030-03-01T10:00:00+00:00', $quote->getPurgeAfter()->format(\DateTimeInterface::ATOM));
    }

    public function testAFailingRollbackIsLoggedWithItsClassOnly(): void
    {
        $this->connection->method('rollBack')->willThrowException(new \LogicException('secret person@example.com'));
        $this->em->method('flush')->willThrowException(new \RuntimeException('write failed'));
        $logged = [];
        $this->logger->expects(self::once())->method('error')->willReturnCallback(function (string $message, array $context) use (&$logged): void {
            $logged = [$message, $context];
        });

        try {
            $this->service()->changeStatus($this->quote(), QuoteStatus::InProgress);
        } catch (\RuntimeException) {
        }

        self::assertSame(['Quote status rollback failed', ['class' => \LogicException::class]], $logged);
        self::assertStringNotContainsString('person@example.com', json_encode($logged));
    }

    public function testASuccessfulRollbackLogsNothing(): void
    {
        $this->logger->expects(self::never())->method('error');

        try {
            $this->service()->changeStatus($this->quote(), QuoteStatus::Accepted);
        } catch (ConflictHttpException) {
        }
    }

    public function testTheLeapDayIsHandledByTheTwentyFourMonthRule(): void
    {
        $quote = $this->service('2026-02-28 23:30:00 UTC')->changeStatus($this->quote(QuoteStatus::InProgress), QuoteStatus::Declined);

        self::assertSame('2028-02-28T23:30:00+00:00', $quote->getPurgeAfter()->format(\DateTimeInterface::ATOM));
    }
}
