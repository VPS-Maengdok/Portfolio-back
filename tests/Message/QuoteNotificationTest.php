<?php

namespace App\Tests\Message;

use App\Message\QuoteNotification;
use App\Tests\Support\QuoteMailFixtures;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

final class QuoteNotificationTest extends TestCase
{
    use QuoteMailFixtures;

    public function testMessageOnlyCarriesTheReference(): void
    {
        $properties = array_map(static fn (\ReflectionProperty $property): string => $property->getName(), (new \ReflectionClass(QuoteNotification::class))->getProperties());

        self::assertSame(['reference'], $properties);
    }

    public function testSerializedMessageHoldsNoPersonalData(): void
    {
        $quote = $this->detailedQuote();
        $encoded = (new PhpSerializer())->encode(new Envelope(new QuoteNotification($quote->getReference())));
        $serialized = $encoded['body'] . json_encode($encoded['headers']);

        self::assertStringContainsString($quote->getReference(), $serialized);
        self::assertStringNotContainsString('client@example.com', $serialized);
        self::assertStringNotContainsString('Example Name', $serialized);
        self::assertStringNotContainsString('Example message', $serialized);
    }
}
