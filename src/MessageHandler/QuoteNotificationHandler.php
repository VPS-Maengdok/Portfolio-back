<?php

namespace App\MessageHandler;

use App\Exception\QuoteMailDeliveryException;
use App\Message\QuoteNotification;
use App\Repository\QuoteRepository;
use App\Service\Quote\QuoteNotificationMailBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
final class QuoteNotificationHandler
{
    private const MISSING_QUOTE = 'Quote no longer exists';

    public function __construct(
        private readonly QuoteRepository $quoteRepository,
        private readonly QuoteNotificationMailBuilder $mailBuilder,
        #[Autowire(service: 'mailer.mailer', lazy: MailerInterface::class)] private readonly MailerInterface $mailer
    ) {}

    public function __invoke(QuoteNotification $message): void
    {
        $quote = $this->quoteRepository->findOneBy(['reference' => $message->reference]);

        if ($quote === null) {
            throw new UnrecoverableMessageHandlingException(self::MISSING_QUOTE);
        }

        try {
            $this->mailer->send($this->mailBuilder->build($quote));
        } catch (\Throwable $exception) {
            throw new QuoteMailDeliveryException($exception::class, (int) $exception->getCode());
        }
    }
}
