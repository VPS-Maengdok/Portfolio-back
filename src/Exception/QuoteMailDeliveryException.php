<?php

namespace App\Exception;

final class QuoteMailDeliveryException extends \RuntimeException
{
    public function __construct(string $causeClass, int $causeCode)
    {
        parent::__construct(sprintf('Quote notification delivery failed (%s, code %d)', $causeClass, $causeCode));
    }
}
