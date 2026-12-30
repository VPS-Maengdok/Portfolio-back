<?php

namespace App\Service\Quote;

use App\Entity\Quote;
use App\Enum\QuoteStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class QuoteAdministrationService
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    public function changeStatus(Quote $quote, QuoteStatus $target): Quote
    {
        $this->em->wrapInTransaction(function () use ($quote, $target): void {
            $this->em->refresh($quote, LockMode::PESSIMISTIC_WRITE);

            if (!$quote->getStatus()->canTransitionTo($target)) {
                throw new ConflictHttpException('quote.status.transition_invalid');
            }

            $quote->setStatus($target);
        });

        return $quote;
    }
}
