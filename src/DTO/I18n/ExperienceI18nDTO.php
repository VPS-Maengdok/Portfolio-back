<?php

namespace App\DTO\I18n;

use Symfony\Component\Validator\Constraints as Assert;

final class ExperienceI18nDTO
{
    #[Assert\Positive(groups: ['update'])]
    public ?int $id = null;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Length(max: 255)]
    public ?string $label;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Length(max: 255)]
    public ?string $slug;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Type('string')]
    public ?string $description;

    #[Assert\Type('string')]
    #[Assert\Length(max: 255)]
    public ?string $companySector = null;

    #[Assert\NotBlank]
    #[Assert\Positive(groups: ['create', 'update'])]
    public ?int $locale = null;
}
