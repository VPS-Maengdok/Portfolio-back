<?php

namespace App\DTO;

use App\Enum\QuoteStatus;
use Symfony\Component\Validator\Constraints as Assert;

final class QuoteStatusDTO
{
    public const FIELDS = ['status'];

    #[Assert\NotBlank]
    #[Assert\Choice(callback: [QuoteStatus::class, 'values'], message: 'quote.status.unknown')]
    public ?string $status = null;
}
