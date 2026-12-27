<?php

namespace App\DTO;

use App\DTO\I18n\PictureI18nDTO;
use App\DTO\Trait\UniqueLocalesTrait;
use Symfony\Component\Validator\Constraints as Assert;

final class PictureDTO
{
    use UniqueLocalesTrait;

    #[Assert\NotBlank(groups: ['create'])]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'picture.slug.invalid')]
    public ?string $slug;

    #[Assert\NotNull(groups: ['create', 'update'])]
    #[Assert\Positive(groups: ['create', 'update'])]
    public ?int $project;

    /** @var PictureI18nDTO[] */
    #[Assert\Valid]
    public ?array $i18n = [];
}
