<?php

namespace App\Service\Quote;

use App\Entity\Quote;
use App\Enum\QuoteStatus;
use App\Repository\QuoteRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class QuoteAdministrationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly QuoteRepository $quoteRepository,
        private readonly ClockInterface $clock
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

        try {
            $this->em->refresh($quote, LockMode::PESSIMISTIC_WRITE);
            $allowed = $quote->getStatus()->canTransitionTo($target);

            if ($allowed) {
                $quote->setStatus($target);

                if ($target->recordsExchange()) {
                    $quote->recordExchange(\DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC')));
                }

                $this->em->flush();
            }
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }

        if (!$allowed) {
            $connection->rollBack();

            throw new ConflictHttpException('quote.status.transition_invalid');
        }

        $connection->commit();

        return $quote;
    }
}
