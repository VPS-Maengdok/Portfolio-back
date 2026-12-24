<?php

namespace App\Tests\MessageHandler;

use App\Entity\Quote;
use App\Exception\QuoteMailDeliveryException;
use App\Message\QuoteNotification;
use App\MessageHandler\QuoteNotificationHandler;
use App\Repository\QuoteRepository;
use App\Tests\Support\QuoteMailFixtures;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Mime\Email;

final class QuoteNotificationHandlerTest extends TestCase
{
    use QuoteMailFixtures;

    private function repository(?Quote $quote): QuoteRepository
    {
        $repository = $this->createMock(QuoteRepository::class);
        $repository->method('findOneBy')->willReturnCallback(fn (array $criteria) => $quote !== null && $criteria === ['reference' => $quote->getReference()] ? $quote : null);

        return $repository;
    }

    public function testFoundQuoteIsMailedOnce(): void
    {
        $quote = $this->quote();
        $sent = [];
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(function (Email $email) use (&$sent): void {
            $sent[] = $email;
        });

        (new QuoteNotificationHandler($this->repository($quote), $this->mailBuilder(), $mailer))(new QuoteNotification($quote->getReference()));

        self::assertCount(1, $sent);
        self::assertStringContainsString($quote->getReference(), $sent[0]->getSubject());
    }

    public function testMissingQuoteIsRejectedWithoutRetryAndWithoutMail(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');

        $this->expectException(UnrecoverableMessageHandlingException::class);

        (new QuoteNotificationHandler($this->repository(null), $this->mailBuilder(), $mailer))(new QuoteNotification(Quote::newReference()));
    }

    public function testMailerFailureIsReducedToItsClassAndCode(): void
    {
        $quote = $this->quote();
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('Rejected client@example.com for Example Name', 550));

        try {
            (new QuoteNotificationHandler($this->repository($quote), $this->mailBuilder(), $mailer))(new QuoteNotification($quote->getReference()));
            self::fail('The handler must fail when the mailer fails');
        } catch (QuoteMailDeliveryException $exception) {
            self::assertStringContainsString(TransportException::class, $exception->getMessage());
            self::assertStringContainsString('550', $exception->getMessage());
            self::assertStringNotContainsString('client@example.com', $exception->getMessage());
            self::assertStringNotContainsString('Example Name', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    public function testTransportConstructionErrorsNeverLeakTheDsn(): void
    {
        $quote = $this->quote();
        $dsn = 'smtps://example-user:example-secret@smtp.example.com:465';
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willThrowException(new \InvalidArgumentException('The "' . $dsn . '" mailer DSN is invalid', 12));

        try {
            (new QuoteNotificationHandler($this->repository($quote), $this->mailBuilder(), $mailer))(new QuoteNotification($quote->getReference()));
            self::fail('The handler must fail when the transport cannot be built');
        } catch (QuoteMailDeliveryException $exception) {
            self::assertStringContainsString(\InvalidArgumentException::class, $exception->getMessage());
            self::assertStringContainsString('12', $exception->getMessage());
            self::assertStringNotContainsString('example-secret', $exception->getMessage());
            self::assertStringNotContainsString('smtp.example.com', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }
}
