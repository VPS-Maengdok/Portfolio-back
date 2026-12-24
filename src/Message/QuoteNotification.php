<?php

namespace App\Message;

final readonly class QuoteNotification
{
    public function __construct(public string $reference) {}
}
