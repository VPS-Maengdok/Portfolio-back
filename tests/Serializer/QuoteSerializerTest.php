<?php

namespace App\Tests\Serializer;

use App\Entity\Quote;
use App\Enum\QuoteType;
use App\Serializer\QuoteSerializer;
use PHPUnit\Framework\TestCase;

final class QuoteSerializerTest extends TestCase
{
    private function quote(): Quote
    {
        $quote = new Quote(QuoteType::Detailed, 'Example Name', 'example@example.com', 'Example message', 'fr', 'example-v1', new \DateTimeImmutable('2026-01-02T03:04:05+00:00'));
        $quote->setSnapshot(['lines' => [['code' => 'example']]], ['currency' => 'EUR', 'low' => 100, 'high' => 200, 'catalogHash' => 'secret-hash']);

        return $quote;
    }

    public function testDetailsExposeTheSnapshotWithoutTheCatalogHash(): void
    {
        $details = (new QuoteSerializer())->details($this->quote());

        self::assertSame(['lines' => [['code' => 'example']]], $details['selection']);
        self::assertSame(['currency' => 'EUR', 'low' => 100, 'high' => 200], $details['estimate']);
        self::assertSame(['in_progress', 'declined'], $details['allowedStatuses']);
        self::assertSame('2026-01-02T03:04:05+00:00', $details['createdAt']);
        self::assertSame('2028-01-02T03:04:05+00:00', $details['purgeAfter']);
    }

    public function testSummaryOmitsPersonalContactAndMessage(): void
    {
        $summary = (new QuoteSerializer())->summary($this->quote());

        self::assertArrayNotHasKey('email', $summary);
        self::assertArrayNotHasKey('message', $summary);
        self::assertSame(100, $summary['estimateLow']);
        self::assertSame(200, $summary['estimateHigh']);
    }

    public function testListComputesThePageCount(): void
    {
        $list = (new QuoteSerializer())->list([$this->quote()], 2, 10, 21);

        self::assertSame(['page' => 2, 'limit' => 10, 'total' => 21, 'pages' => 3], $list['pagination']);
        self::assertCount(1, $list['items']);
    }
}
