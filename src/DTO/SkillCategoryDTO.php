<?php

namespace App\DTO;

use App\DTO\I18n\SkillCategoryI18nDTO;
use App\DTO\Trait\UniqueLocalesTrait;
use Symfony\Component\Validator\Constraints as Assert;

final class SkillCategoryDTO
{
    use UniqueLocalesTrait;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'skill_category.code.invalid')]
    #[Assert\Length(max: 64)]
    public ?string $code = null;

    #[Assert\Range(min: 0, max: 1000)]
    public int $position = 0;

    /** @var SkillCategoryI18nDTO[] */
    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Valid]
    public ?array $i18n = [];
}
