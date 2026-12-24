<?php

namespace App\Tests\Service;

use App\DTO\QuoteRequestDTO;
use App\Entity\Quote;
use App\Message\QuoteNotification;
use App\Repository\LocaleRepository;
use App\Repository\ServiceOptionRepository;
use App\Service\Quote\CatalogHasher;
use App\Service\Quote\FormTokenService;
use App\Service\Quote\QuoteEstimateService;
use App\Service\Quote\QuoteRequestService;
use App\Service\Shared\LocaleRequestService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class QuoteRequestServiceTest extends TestCase
{
    private function dto(array $fields = []): QuoteRequestDTO
    {
        $dto = new QuoteRequestDTO();
        $dto->type = 'question';
        $dto->name = 'Example Name';
        $dto->email = 'example@example.com';
        $dto->message = 'Example message';
        $dto->locale = 'en';
        $dto->consent = true;
        $dto->consentVersion = 'example-v1';
        $dto->formToken = 'garbage';

        foreach ($fields as $name => $value) {
            $dto->{$name} = $value;
        }

        return $dto;
    }

    private function service(EntityManagerInterface $em, MockClock $clock, ?MessageBusInterface $bus = null): QuoteRequestService
    {
        return new QuoteRequestService(
            new FormTokenService($clock, 'example-secret'),
            new QuoteEstimateService($this->createMock(ServiceOptionRepository::class), new CatalogHasher()),
            new LocaleRequestService($this->createMock(LocaleRepository::class)),
            $em,
            $clock,
            $bus ?? $this->bus(),
            new NullLogger()
        );
    }

    public function testFilledHoneypotLooksLikeASuccessAndWritesNothing(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');
        $em->expects(self::never())->method('flush');

        $submission = $this->service($em, new MockClock('2026-01-01 10:00:00 UTC'))->submit($this->dto(['website' => 'https://example.com']));

        self::assertFalse($submission->isPriceChanged());
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $submission->reference);
        self::assertSame('2026-01-01T10:00:00+00:00', $submission->createdAt->format(\DateTimeInterface::ATOM));
    }

    public function testHoneypotReferencesAreRandom(): void
    {
        $service = $this->service($this->createMock(EntityManagerInterface::class), new MockClock('2026-01-01 10:00:00 UTC'));
        $dto = $this->dto(['website' => 'x']);

        self::assertNotSame($service->submit($dto)->reference, $service->submit($dto)->reference);
    }

    public function testInvalidTokenWritesNothing(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage('quote.token_invalid');

        $this->service($em, new MockClock('2026-01-01 10:00:00 UTC'))->submit($this->dto());
    }

    public function testQuestionIsPersistedWithoutSnapshotAndPurgeDate(): void
    {
        $clock = new MockClock('2026-01-01 10:00:00 UTC');
        $token = (new FormTokenService($clock, 'example-secret'))->issue()['token'];
        $clock->sleep(10);
        $saved = null;
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')->willReturnCallback(function (Quote $quote) use (&$saved): void {
            $saved = $quote;
        });
        $em->expects(self::once())->method('flush');

        $submission = $this->service($em, $clock)->submit($this->dto(['formToken' => $token]));

        self::assertSame($saved->getReference(), $submission->reference);
        self::assertNull($saved->getSelection());
        self::assertNull($saved->getEstimate());
        self::assertSame('2026-01-01 10:00:10', $saved->getConsentAt()->format('Y-m-d H:i:s'));
        self::assertSame('2028-01-01 10:00:10', $saved->getPurgeAfter()->format('Y-m-d H:i:s'));
        self::assertSame($saved->getCreatedAt(), $saved->getLastExchangeAt());
    }

    private function bus(array &$dispatched = [], ?\Throwable $failure = null): MessageBusInterface
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message) use (&$dispatched, $failure): Envelope {
            if ($failure !== null) {
                throw $failure;
            }

            $dispatched[] = $message;

            return new Envelope($message);
        });

        return $bus;
    }

    public function testSavedRequestIsQueuedAfterTheFlushWithOnlyItsReference(): void
    {
        $clock = new MockClock('2026-01-01 10:00:00 UTC');
        $token = (new FormTokenService($clock, 'example-secret'))->issue()['token'];
        $clock->sleep(10);
        $events = [];
        $saved = null;
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(function (Quote $quote) use (&$saved): void {
            $saved = $quote;
        });
        $em->method('flush')->willReturnCallback(function () use (&$events): void {
            $events[] = 'flush';
        });
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->willReturnCallback(function (object $message) use (&$events): Envelope {
            $events[] = $message;

            return new Envelope($message);
        });

        $submission = $this->service($em, $clock, $bus)->submit($this->dto(['formToken' => $token]));

        self::assertSame('flush', $events[0]);
        self::assertEquals(new QuoteNotification($saved->getReference()), $events[1]);
        self::assertSame($saved->getReference(), $submission->reference);
    }

    public function testQueueFailureDoesNotFailTheSubmission(): void
    {
        $clock = new MockClock('2026-01-01 10:00:00 UTC');
        $token = (new FormTokenService($clock, 'example-secret'))->issue()['token'];
        $clock->sleep(10);
        $dispatched = [];

        $submission = $this->service($this->createMock(EntityManagerInterface::class), $clock, $this->bus($dispatched, new \RuntimeException('queue down')))->submit($this->dto(['formToken' => $token]));

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $submission->reference);
        self::assertSame([], $dispatched);
    }

    public function testHoneypotAndInvalidTokenQueueNothing(): void
    {
        $dispatched = [];
        $service = $this->service($this->createMock(EntityManagerInterface::class), new MockClock('2026-01-01 10:00:00 UTC'), $this->bus($dispatched));

        $service->submit($this->dto(['website' => 'x']));

        try {
            $service->submit($this->dto());
            self::fail('The invalid token must be refused');
        } catch (UnprocessableEntityHttpException) {
        }

        self::assertSame([], $dispatched);
    }
}
