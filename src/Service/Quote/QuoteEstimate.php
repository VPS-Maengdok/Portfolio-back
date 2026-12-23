<?php

namespace App\Service\Quote;

final readonly class QuoteEstimate
{
    public const CURRENCY = 'EUR';

    public function __construct(
        public int $low,
        public int $high,
        public int $weeksMin,
        public int $weeksMax,
        public array $lines,
        public string $catalogHash
    ) {}

    public function toArray(): array
    {
        return [
            'currency' => self::CURRENCY,
            'low' => $this->low,
            'high' => $this->high,
            'weeksMin' => $this->weeksMin,
            'weeksMax' => $this->weeksMax,
            'lines' => $this->lines,
            'catalogHash' => $this->catalogHash,
        ];
    }
}
