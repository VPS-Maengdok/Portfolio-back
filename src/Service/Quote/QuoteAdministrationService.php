<?php

namespace App\Service\Quote;

use App\Entity\Quote;
use App\Enum\QuoteStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class QuoteAdministrationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock
    ) {}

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
