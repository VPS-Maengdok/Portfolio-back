<?php

namespace App\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final class CompanyDTO
{
    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Length(max: 255)]
    public ?string $label;

    #[Assert\Length(max: 255)]
    #[Assert\Url(protocols: ['http', 'https'], requireTld: true, message: 'company.url.invalid')]
    public ?string $url = null;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Length(max: 255)]
    public ?string $city;

    #[Assert\NotNull(groups: ['create', 'update'])]
    #[Assert\Positive]
    public ?int $country;
}
