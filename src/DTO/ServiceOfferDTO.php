<?php

namespace App\DTO;

use App\DTO\I18n\ServiceOfferI18nDTO;
use App\DTO\Trait\UniqueLocalesTrait;
use Symfony\Component\Validator\Constraints as Assert;

final class ServiceOfferDTO
{
    use UniqueLocalesTrait;

    public const PERIODS = ['month'];

    #[Assert\NotNull(groups: ['create', 'update'])]
    #[Assert\Range(min: 0, max: 1000000, notInRangeMessage: 'service_offer.price_from.invalid')]
    public ?int $priceFrom = null;

    #[Assert\Choice(choices: self::PERIODS, message: 'service_offer.period.invalid')]
    public ?string $period = null;

    public bool $isHighlighted = false;

    public bool $isExample = false;

    public bool $isActive = true;

    #[Assert\Range(min: 0, max: 1000)]
    public int $position = 0;

    /** @var ServiceOfferI18nDTO[] */
    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Valid]
    public ?array $i18n = [];
}
