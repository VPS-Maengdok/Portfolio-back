<?php

namespace App\DTO;

use App\DTO\I18n\ProjectI18nDTO;
use DateTimeImmutable;
use Symfony\Component\Validator\Constraints as Assert;

final class ProjectDTO
{
    #[Assert\NotBlank(groups: ['create', 'update'])]
    public ?DateTimeImmutable $creationDate;

    #[Assert\NotNull(groups: ['create', 'update'])]
    #[Assert\Type('bool')]
    public ?bool $isHidden;

    #[Assert\Type('bool')]
    public ?bool $isExample = null;

    #[Assert\Type('bool')]
    public ?bool $isCompanyVisible = null;

    #[Assert\Type('bool')]
    public ?bool $isSchoolVisible = null;

    #[Assert\Range(min: 1, max: 520, notInRangeMessage: 'project.duration_weeks.invalid')]
    public ?int $durationWeeks = null;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Positive]
    public ?int $status = null;

    #[Assert\Positive]
    public ?int $company = null;

    #[Assert\Positive]
    public ?int $school = null;

    #[Assert\Positive]
    public ?int $curriculum = null;

    /** @var ProjectI18nDTO[] */
    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Valid]
    public ?array $i18n = [];

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $tag = [];   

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
    public ?array $technology = [];  

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $picture = [];   

    /**
     * @var int[]
     */
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Type('integer'),
        new Assert\Positive(),
    ])]
    public ?array $link = [];   
}
