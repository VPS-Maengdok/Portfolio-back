<?php

namespace App\Service\Quote;

final readonly class QuoteSubmission
{
    public function __construct(
        public ?string $reference,
        public ?\DateTimeImmutable $createdAt,
        public ?QuoteEstimate $currentEstimate
    ) {}

    public function isPriceChanged(): bool
    {
        return $this->currentEstimate !== null;
    }
}
