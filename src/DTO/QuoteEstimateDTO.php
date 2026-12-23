<?php

namespace App\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final class QuoteEstimateDTO
{
    public const FIELDS = ['type', 'features', 'complexity', 'delay'];

    private const CODE_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: self::CODE_PATTERN, message: 'quote.code.invalid')]
    #[Assert\Length(max: 64)]
    public ?string $type = null;

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: self::CODE_PATTERN, message: 'quote.code.invalid')]
    #[Assert\Length(max: 64)]
    public ?string $complexity = null;

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: self::CODE_PATTERN, message: 'quote.code.invalid')]
    #[Assert\Length(max: 64)]
    public ?string $delay = null;

    /** @var string[] */
    #[Assert\Count(max: 50, maxMessage: 'quote.features.too_many')]
    #[Assert\Unique(message: 'quote.features.duplicate')]
    #[Assert\All([
        new Assert\Type('string'),
        new Assert\Regex(pattern: self::CODE_PATTERN, message: 'quote.code.invalid'),
        new Assert\Length(max: 64),
    ])]
    public array $features = [];
}
