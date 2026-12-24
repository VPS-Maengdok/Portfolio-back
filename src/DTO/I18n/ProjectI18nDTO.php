<?php

namespace App\DTO\I18n;

use Symfony\Component\Validator\Constraints as Assert;

final class ProjectI18nDTO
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

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Type('string')]
    public ?string $shortDescription;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Type('string')]
    public ?string $cvDescription;

    #[Assert\Type('string')]
    #[Assert\Length(max: 10000, maxMessage: 'project.case_study.too_long')]
    public ?string $problem = null;

    #[Assert\Type('string')]
    #[Assert\Length(max: 10000, maxMessage: 'project.case_study.too_long')]
    public ?string $solution = null;

    #[Assert\Type('string')]
    #[Assert\Length(max: 10000, maxMessage: 'project.case_study.too_long')]
    public ?string $result = null;

    #[Assert\Type('string')]
    #[Assert\Length(max: 255, maxMessage: 'project.case_study.role_too_long')]
    public ?string $role = null;

    #[Assert\Type('string')]
    #[Assert\Length(max: 255)]
    public ?string $companySector = null;

    #[Assert\NotBlank]
    #[Assert\Positive(groups: ['create', 'update'])]
    public ?int $locale = null;
}
