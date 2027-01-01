<?php

namespace App\DTO;

use App\DTO\I18n\CurriculumI18nDTO;
use App\Enum\ContractType;
use Symfony\Component\Validator\Constraints as Assert;

final class CurriculumDTO
{
    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Length(max: 255)]
    public ?string $firstname;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Length(max: 255)]
    public ?string $lastname;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Length(max: 255)]
    public ?string $city;

    #[Assert\NotNull(groups: ['create', 'update'])]
    #[Assert\Type('bool')]
    public ?bool $isFreelance;

    #[Assert\Length(max: 255)]
    public ?string $freelanceCompanyName = null;

    #[Assert\NotNull(groups: ['create', 'update'])]
    #[Assert\Type('bool')]
    public ?bool $isAvailable;

    #[Assert\NotNull(groups: ['create', 'update'])]
    #[Assert\Type('bool')]
    public ?bool $hasVisa;

    #[Assert\Choice(callback: [ContractType::class, 'values'], message: 'curriculum.contract_type.invalid')]
    public ?string $contractType = null;

    #[Assert\Type('bool')]
    public ?bool $isOpenToFreelance = null;

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $visaAvailableFor = [];

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $workType = [];

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $link = [];

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $experience = [];

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $education = [];

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $technology = [];

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $skill = [];

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $project = [];

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $language = [];

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $expectedCountry = [];

    /** @var CurriculumI18nDTO[] */
    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Valid]
    public ?array $i18n = [];

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Positive]
    public ?int $location;

    public function normalizedFreelanceCompanyName(): ?string
    {
        $name = preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', (string) $this->freelanceCompanyName);

        return $name === null || $name === '' ? null : $name;
    }
}
