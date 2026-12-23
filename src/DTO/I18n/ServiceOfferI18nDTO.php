<?php

namespace App\DTO\I18n;

use Symfony\Component\Validator\Constraints as Assert;

final class ServiceOfferI18nDTO
{
    #[Assert\Positive(groups: ['update'])]
    public ?int $id = null;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Length(max: 255)]
    public ?string $label = null;

    /** @var string[] */
    #[Assert\Type('array')]
    #[Assert\Count(max: 20)]
    #[Assert\All([
        new Assert\Type('string'),
        new Assert\NotBlank(),
        new Assert\Length(max: 255),
    ])]
    public ?array $items = [];

    #[Assert\NotBlank]
    #[Assert\Positive(groups: ['create', 'update'])]
    public ?int $locale = null;
}
