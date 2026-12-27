<?php

namespace App\DTO\I18n;

use Symfony\Component\Validator\Constraints as Assert;

final class PictureI18nDTO
{
    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Length(max: 255)]
    public ?string $alt = null;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Positive(groups: ['create', 'update'])]
    public ?int $locale = null;
}
