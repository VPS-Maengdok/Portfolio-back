<?php

namespace App\Service\Quote;

use App\Entity\Quote;
use App\Enum\QuoteStatus;
use App\Repository\QuoteRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class QuoteAdministrationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly QuoteRepository $quoteRepository,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger
    ) {}

    public function deleteQuote(Quote $quote): int
    {
        return $this->em->wrapInTransaction(function () use ($quote): int {
            $this->em->remove($quote);
            $this->em->flush();

            return 1;
        });
    }

    public function deleteByEmail(string $normalizedEmail): int
    {
        return $this->em->wrapInTransaction(fn (): int => $this->quoteRepository->deleteByEmail($normalizedEmail));
    }

    public function changeStatus(Quote $quote, QuoteStatus $target): Quote
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        $missing = false;
        $allowed = false;

        try {
            $missing = $this->quoteRepository->lockById((int) $quote->getId()) === null;

            if ($missing) {
                $this->em->detach($quote);
            } else {
                $this->em->refresh($quote);
            }

            $allowed = !$missing && $quote->getStatus()->canTransitionTo($target);

            if ($allowed) {
                $quote->setStatus($target);

                if ($target->recordsExchange()) {
                    $quote->recordExchange(\DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC')));
                }

                $this->em->flush();
            }
        } catch (\Throwable $exception) {
            $this->abort($connection);

            throw $exception;
        }

        if ($missing) {
            $this->abort($connection);

            throw new NotFoundHttpException('quote.not_found');
        }

        if (!$allowed) {
            $this->abort($connection);

            throw new ConflictHttpException('quote.status.transition_invalid');
        }

        try {
            $connection->commit();
        } catch (\Throwable $exception) {
            $this->abort($connection);

            throw $exception;
        }

        return $quote;
    }

    private function abort(Connection $connection): void
    {
        try {
            $connection->rollBack();
        } catch (\Throwable $exception) {
            $this->logger->error('Quote status rollback failed', ['class' => $exception::class]);
        }
    }
}
