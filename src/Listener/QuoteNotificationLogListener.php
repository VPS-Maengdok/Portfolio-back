<?php

namespace App\Listener;

use App\Message\QuoteNotification;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;

final class QuoteNotificationLogListener
{
    public function __construct(private readonly LoggerInterface $logger) {}

    #[AsEventListener]
    public function onHandled(WorkerMessageHandledEvent $event): void
    {
        $context = $this->context($event->getEnvelope());

        if ($context !== null) {
            $this->logger->info('Quote notification sent', $context);
        }
    }

    #[AsEventListener]
    public function onFailed(WorkerMessageFailedEvent $event): void
    {
        $context = $this->context($event->getEnvelope());

        if ($context === null) {
            return;
        }

        $context['willRetry'] = $event->willRetry();
        $this->logger->error('Quote notification failed', $context);
    }

    private function context(Envelope $envelope): ?array
    {
        $message = $envelope->getMessage();

        if (!$message instanceof QuoteNotification) {
            return null;
        }

        $redelivery = $envelope->last(RedeliveryStamp::class);

        return [
            'reference' => $message->reference,
            'messageId' => $envelope->last(TransportMessageIdStamp::class)?->getId(),
            'attempt' => ($redelivery?->getRetryCount() ?? 0) + 1,
        ];
    }
}
