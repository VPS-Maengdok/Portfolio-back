<?php

namespace App\Tests\Enum;

use App\Enum\QuoteStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuoteStatusTest extends TestCase
{
    public static function validTransitions(): iterable
    {
        yield ['new', 'in_progress'];
        yield ['new', 'declined'];
        yield ['in_progress', 'replied'];
        yield ['in_progress', 'accepted'];
        yield ['in_progress', 'declined'];
        yield ['replied', 'in_progress'];
        yield ['replied', 'accepted'];
        yield ['replied', 'declined'];
    }

    public static function invalidTransitions(): iterable
    {
        yield ['new', 'new'];
        yield ['new', 'replied'];
        yield ['new', 'accepted'];
        yield ['in_progress', 'new'];
        yield ['in_progress', 'in_progress'];
        yield ['replied', 'new'];
        yield ['accepted', 'in_progress'];
        yield ['accepted', 'declined'];
        yield ['declined', 'new'];
        yield ['declined', 'accepted'];
    }

    #[DataProvider('validTransitions')]
    public function testValidTransitions(string $from, string $to): void
    {
        self::assertTrue(QuoteStatus::from($from)->canTransitionTo(QuoteStatus::from($to)));
    }

    #[DataProvider('invalidTransitions')]
    public function testInvalidTransitions(string $from, string $to): void
    {
        self::assertFalse(QuoteStatus::from($from)->canTransitionTo(QuoteStatus::from($to)));
    }

    public function testValuesListEveryStatus(): void
    {
        self::assertSame(['new', 'in_progress', 'replied', 'accepted', 'declined'], QuoteStatus::values());
    }

    public function testTerminalStatusesHaveNoTransition(): void
    {
        self::assertSame([], QuoteStatus::Accepted->allowedTransitions());
        self::assertSame([], QuoteStatus::Declined->allowedTransitions());
    }
}
