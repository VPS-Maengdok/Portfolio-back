<?php

namespace App\Tests\Functional;

use App\Message\QuoteNotification;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\Connection as TransportConnection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

#[Group('database')]
final class PurgeFailedMessagesCommandTest extends DatabaseTestCase
{
    private const QUEUE = 'example_utc';

    private function message(string $queue, string $age): void
    {
        $this->em->getConnection()->insert('messenger_messages', [
            'body' => '{"reference":"example"}',
            'headers' => '[]',
            'queue_name' => $queue,
            'created_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify($age)->format('Y-m-d H:i:s'),
            'available_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify($age)->format('Y-m-d H:i:s'),
        ]);
    }

    private function purge(array $input = []): CommandTester
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:messenger:purge-failed'));
        $tester->execute($input);

        return $tester;
    }

    private function queues(): array
    {
        return $this->em->getConnection()->fetchFirstColumn('SELECT queue_name || \':\' || COUNT(*) FROM messenger_messages GROUP BY queue_name ORDER BY queue_name');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->em->getConnection()->executeStatement('DELETE FROM messenger_messages');
    }

    public function testOnlyFailedMessagesOlderThanThirtyDaysAreDeleted(): void
    {
        $this->message('failed', '-31 days');
        $this->message('failed', '-45 days');
        $this->message('failed', '-29 days');
        $this->message('async', '-60 days');

        $tester = $this->purge();

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(['async:1', 'failed:1'], $this->queues());
        self::assertStringContainsString('2', $tester->getDisplay());
        self::assertStringContainsString('30', $tester->getDisplay());
    }

    public function testDryRunWritesNothing(): void
    {
        $this->message('failed', '-31 days');
        $this->message('failed', '-1 day');

        $tester = $this->purge(['--dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(['failed:2'], $this->queues());
        self::assertStringContainsString('1', $tester->getDisplay());
    }

    public function testTheRetentionCanBeChangedAndInvalidValuesAreRefused(): void
    {
        $this->message('failed', '-8 days');
        $this->message('failed', '-2 days');

        self::assertSame(0, $this->purge(['--days' => '7'])->getStatusCode());
        self::assertSame(['failed:1'], $this->queues());

        foreach (['0', '-1', 'abc', '3651', '1.5'] as $value) {
            self::assertSame(2, $this->purge(['--days' => $value])->getStatusCode(), $value);
        }
        self::assertSame(['failed:1'], $this->queues());
    }

    public function testTheDoctrineTransportStoresUtcWhateverThePhpTimezone(): void
    {
        $original = date_default_timezone_get();
        date_default_timezone_set('Asia/Seoul');

        try {
            $transport = new TransportConnection(['table_name' => 'messenger_messages', 'queue_name' => self::QUEUE, 'auto_setup' => false], $this->em->getConnection());
            $transport->send('{"example":true}', []);
            $stored = $this->em->getConnection()->fetchOne('SELECT created_at FROM messenger_messages WHERE queue_name = ?', [self::QUEUE]);
        } finally {
            date_default_timezone_set($original);
        }

        $createdAt = new \DateTimeImmutable($stored, new \DateTimeZone('UTC'));
        self::assertEqualsWithDelta(time(), $createdAt->getTimestamp(), 10);
    }

    public function testThePurgeBoundaryHoldsWhateverThePhpTimezone(): void
    {
        $original = date_default_timezone_get();
        $this->message('failed', '-31 days');
        $this->message('failed', '-29 days');
        date_default_timezone_set('Asia/Seoul');

        try {
            $tester = $this->purge();
        } finally {
            date_default_timezone_set($original);
        }

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(['failed:1'], $this->queues());
    }

    public function testNothingToPurgeIsASuccess(): void
    {
        self::assertSame(0, $this->purge()->getStatusCode());
    }

    public function testAMessageOfADeletedQuoteEndsInTheFailedTransportWithoutRetry(): void
    {
        $container = static::getContainer();
        $failed = $container->get('messenger.transport.failed');
        self::assertInstanceOf(InMemoryTransport::class, $failed);
        $retried = null;
        $captured = null;
        $container->get('event_dispatcher')->addListener(WorkerMessageFailedEvent::class, static function (WorkerMessageFailedEvent $event) use (&$retried, &$captured, $failed): void {
            $retried = $event->willRetry();
            $captured = $failed->getSent();
        }, -150);

        $container->get(MessageBusInterface::class)->dispatch(new QuoteNotification(str_repeat('c', 32)));
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('messenger:consume'));
        $tester->execute(['receivers' => ['async'], '--limit' => 1, '--time-limit' => 5]);

        self::assertFalse($retried, $tester->getDisplay());
        self::assertCount(1, $captured);
        self::assertEquals(new QuoteNotification(str_repeat('c', 32)), $captured[0]->getMessage());
    }
}
