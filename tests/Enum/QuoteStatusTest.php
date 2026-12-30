<?php

namespace App\Tests\Enum;

use App\Enum\QuoteStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuoteStatusTest extends TestCase
{
    private const ALLOWED = [
        'new' => ['in_progress', 'declined'],
        'in_progress' => ['replied', 'accepted', 'declined'],
        'replied' => ['in_progress', 'accepted', 'declined'],
        'accepted' => [],
        'declined' => [],
    ];

    public static function everyPair(): iterable
    {
        foreach (self::ALLOWED as $from => $targets) {
            foreach (array_keys(self::ALLOWED) as $to) {
                yield $from . ' to ' . $to => [$from, $to, in_array($to, $targets, true)];
            }
        }
    }

    #[DataProvider('everyPair')]
    public function testTransitionMatrix(string $from, string $to, bool $allowed): void
    {
        self::assertSame($allowed, QuoteStatus::from($from)->canTransitionTo(QuoteStatus::from($to)));
    }

    public function testMatrixCoversTwentyFivePairs(): void
    {
        self::assertCount(25, iterator_to_array(self::everyPair()));
    }

    public function testValuesListEveryStatus(): void
    {
        self::assertSame(array_keys(self::ALLOWED), QuoteStatus::values());
    }

    public function testAllowedTransitionsMatchTheMatrix(): void
    {
        foreach (self::ALLOWED as $from => $targets) {
            self::assertSame($targets, array_map(static fn (QuoteStatus $status): string => $status->value, QuoteStatus::from($from)->allowedTransitions()));
        }
    }

    public function testOnlyRepliedAcceptedAndDeclinedRecordAnExchange(): void
    {
        $recording = array_filter(QuoteStatus::cases(), static fn (QuoteStatus $status): bool => $status->recordsExchange());

        self::assertSame(['replied', 'accepted', 'declined'], array_map(static fn (QuoteStatus $status): string => $status->value, array_values($recording)));
    }
}
