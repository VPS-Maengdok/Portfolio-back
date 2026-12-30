<?php

namespace App\Serializer;

use App\Entity\Quote;
use App\Enum\QuoteStatus;

final class QuoteSerializer
{
    public function list(array $quotes, int $page, int $limit, int $total): array
    {
        return [
            'items' => array_map($this->summary(...), $quotes),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => (int) ceil($total / $limit),
            ],
        ];
    }

    public function export(string $email, array $quotes): array
    {
        return [
            'email' => $email,
            'count' => count($quotes),
            'items' => array_map($this->details(...), $quotes),
        ];
    }

    public function summary(Quote $quote): array
    {
        $estimate = $quote->getEstimate();

        return [
            'reference' => $quote->getReference(),
            'type' => $quote->getType()->value,
            'status' => $quote->getStatus()->value,
            'name' => $quote->getName(),
            'locale' => $quote->getLocale(),
            'estimateLow' => $estimate['low'] ?? null,
            'estimateHigh' => $estimate['high'] ?? null,
            'createdAt' => $this->date($quote->getCreatedAt()),
            'lastExchangeAt' => $this->date($quote->getLastExchangeAt()),
        ];
    }

    public function details(Quote $quote): array
    {
        $estimate = $quote->getEstimate();
        unset($estimate['catalogHash']);

        return [
            'reference' => $quote->getReference(),
            'type' => $quote->getType()->value,
            'status' => $quote->getStatus()->value,
            'allowedStatuses' => array_map(static fn (QuoteStatus $status): string => $status->value, $quote->getStatus()->allowedTransitions()),
            'name' => $quote->getName(),
            'email' => $quote->getEmail(),
            'message' => $quote->getMessage(),
            'locale' => $quote->getLocale(),
            'selection' => $quote->getSelection(),
            'estimate' => $estimate,
            'consentVersion' => $quote->getConsentVersion(),
            'consentAt' => $this->date($quote->getConsentAt()),
            'createdAt' => $this->date($quote->getCreatedAt()),
            'lastExchangeAt' => $this->date($quote->getLastExchangeAt()),
            'purgeAfter' => $this->date($quote->getPurgeAfter()),
        ];
    }

    private function date(\DateTimeImmutable $date): string
    {
        return $date->format(\DateTimeInterface::ATOM);
    }
}
