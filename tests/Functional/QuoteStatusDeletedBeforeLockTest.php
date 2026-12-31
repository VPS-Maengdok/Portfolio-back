<?php

namespace App\Tests\Functional;

use App\Entity\Quote;
use App\Enum\QuoteStatus;
use App\Enum\QuoteType;
use App\Service\Quote\QuoteAdministrationService;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[Group('database')]
final class QuoteStatusDeletedBeforeLockTest extends DatabaseTestCase
{
    public function testAQuoteDeletedAfterItWasReadIsANotFoundAndNotAServerError(): void
    {
        $quote = new Quote(QuoteType::Question, 'Example Name', 'example@example.com', 'Example message', 'en', 'example-v1', new \DateTimeImmutable('2026-01-01T00:00:00+00:00'));
        $this->em->persist($quote);
        $this->em->flush();

        $this->em->getConnection()->executeStatement('DELETE FROM quote WHERE reference = ?', [$quote->getReference()]);

        try {
            static::getContainer()->get(QuoteAdministrationService::class)->changeStatus($quote, QuoteStatus::InProgress);
            self::fail('A deleted quote must be a not found');
        } catch (NotFoundHttpException $caught) {
            self::assertSame('quote.not_found', $caught->getMessage());
        }
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM quote WHERE reference = ?', [$quote->getReference()]));
    }
}
