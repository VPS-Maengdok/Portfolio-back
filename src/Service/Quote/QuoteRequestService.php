<?php

namespace App\Service\Quote;

use App\DTO\QuoteRequestDTO;
use App\Entity\Quote;
use App\Enum\QuoteType;
use App\Message\QuoteNotification;
use App\Service\Shared\LocaleRequestService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final class QuoteRequestService
{
    public function __construct(
        private readonly FormTokenService $formTokenService,
        private readonly QuoteEstimateService $quoteEstimateService,
        private readonly LocaleRequestService $localeRequestService,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly MessageBusInterface $messageBus,
        private readonly LoggerInterface $logger
    ) {}

    public function submit(QuoteRequestDTO $dto): QuoteSubmission
    {
        $now = \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC'));

        if ($dto->isHoneypotFilled()) {
            return new QuoteSubmission(Quote::newReference(), $now, null);
        }

        $this->formTokenService->assertValid($dto->formToken);

        $quote = new Quote(QuoteType::from($dto->type), trim($dto->name), trim($dto->email), trim($dto->message), $dto->locale, $dto->consentVersion, $now);

        if ($quote->getType() === QuoteType::Detailed) {
            $locale = $this->localeRequestService->getLocale($dto->locale);
            $estimate = $this->quoteEstimateService->estimate($dto->selection->type, $dto->selection->complexity, $dto->selection->delay, $dto->selection->features, $locale->getId());

            if (!hash_equals($estimate->catalogHash, (string) $dto->catalogHash)) {
                return new QuoteSubmission(null, null, $estimate);
            }

            $summary = $estimate->toArray();
            $lines = $summary['lines'];
            unset($summary['lines']);
            $quote->setSnapshot(['lines' => $lines], $summary);
        }

        $this->em->persist($quote);
        $this->em->flush();
        $this->queueNotification($quote->getReference());

        return new QuoteSubmission($quote->getReference(), $quote->getCreatedAt(), null);
    }

    private function queueNotification(string $reference): void
    {
        try {
            $this->messageBus->dispatch(new QuoteNotification($reference));
        } catch (\Throwable $exception) {
            $this->logger->error('Quote notification could not be queued', ['reference' => $reference, 'exception' => $exception::class]);
        }
    }
}
