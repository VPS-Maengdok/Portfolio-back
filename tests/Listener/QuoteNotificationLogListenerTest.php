<?php

namespace App\Tests\Listener;

use App\Listener\QuoteNotificationLogListener;
use App\Message\QuoteNotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;

final class QuoteNotificationLogListenerTest extends TestCase
{
    private function logger(array &$records): AbstractLogger
    {
        return new class($records) extends AbstractLogger {
            public function __construct(private array &$records) {}

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };
    }

    private function envelope(object $message, int $retries = 0): Envelope
    {
        $envelope = (new Envelope($message))->with(new TransportMessageIdStamp(42));

        return $retries > 0 ? $envelope->with(new RedeliveryStamp($retries)) : $envelope;
    }

    public function testHandledMessageLogsOnlyReferenceMessageIdAndAttempt(): void
    {
        $records = [];
        $listener = new QuoteNotificationLogListener($this->logger($records));

        $listener->onHandled(new WorkerMessageHandledEvent($this->envelope(new QuoteNotification('example-reference')), 'async'));

        self::assertCount(1, $records);
        self::assertSame('info', $records[0]['level']);
        self::assertSame(['reference' => 'example-reference', 'messageId' => '42', 'attempt' => 1], $records[0]['context']);
    }

    public function testFailureLogsOnlyTheSanitizedFieldsAndNeverTheExceptionMessage(): void
    {
        $records = [];
        $listener = new QuoteNotificationLogListener($this->logger($records));
        $event = new WorkerMessageFailedEvent($this->envelope(new QuoteNotification('example-reference'), 2), 'async', new \RuntimeException('client@example.com Example Name'));
        $event->setForRetry();

        $listener->onFailed($event);

        self::assertCount(1, $records);
        self::assertSame('error', $records[0]['level']);
        self::assertSame(['reference' => 'example-reference', 'messageId' => '42', 'attempt' => 3, 'willRetry' => true], $records[0]['context']);
        self::assertStringNotContainsString('client@example.com', json_encode($records));
        self::assertStringNotContainsString('Example Name', json_encode($records));
    }

    public function testOtherMessagesAreNotLogged(): void
    {
        $records = [];
        $listener = new QuoteNotificationLogListener($this->logger($records));

        $listener->onHandled(new WorkerMessageHandledEvent($this->envelope(new \stdClass()), 'async'));
        $listener->onFailed(new WorkerMessageFailedEvent($this->envelope(new \stdClass()), 'async', new \RuntimeException('x')));

        self::assertSame([], $records);
    }
}
