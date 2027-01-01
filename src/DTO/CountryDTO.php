<?php

namespace App\DTO;

use App\DTO\I18n\CountryI18nDTO;
use App\Enum\VisaType;
use Symfony\Component\Validator\Constraints as Assert;

final class CountryDTO
{
    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Length(max: 255)]
    public ?string $shortened = null;

    #[Assert\Choice(callback: [VisaType::class, 'values'], message: 'country.visa_type.invalid')]
    public ?string $visaType = null;

    /** @var CountryI18nDTO[] */
    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Valid]
    public array $i18n = [];
}
