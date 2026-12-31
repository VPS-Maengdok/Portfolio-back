<?php

namespace App\Tests\Entity;

use App\Entity\Quote;
use App\Enum\QuoteType;
use PHPUnit\Framework\TestCase;

final class QuoteTest extends TestCase
{
    public function testNewQuoteStartsItsRetentionAtCreation(): void
    {
        $quote = new Quote(QuoteType::Question, 'Example Name', 'example@example.com', 'Example message', 'en', 'example-v1', new \DateTimeImmutable('2026-01-31T10:00:00+00:00'));

        self::assertEquals($quote->getCreatedAt(), $quote->getLastExchangeAt());
        self::assertSame('2028-01-31T10:00:00+00:00', $quote->getPurgeAfter()->format(\DateTimeInterface::ATOM));
    }

    public function testRecordExchangeRecomputesThePurgeDateFromTheExchange(): void
    {
        $quote = new Quote(QuoteType::Question, 'Example Name', 'example@example.com', 'Example message', 'en', 'example-v1', new \DateTimeImmutable('2026-01-01T00:00:00+00:00'));

        $quote->recordExchange(new \DateTimeImmutable('2026-06-15T12:00:00+00:00'));

        self::assertSame('2026-06-15T12:00:00+00:00', $quote->getLastExchangeAt()->format(\DateTimeInterface::ATOM));
        self::assertSame('2028-06-15T12:00:00+00:00', $quote->getPurgeAfter()->format(\DateTimeInterface::ATOM));
        self::assertSame('2026-01-01T00:00:00+00:00', $quote->getCreatedAt()->format(\DateTimeInterface::ATOM));
    }
}
