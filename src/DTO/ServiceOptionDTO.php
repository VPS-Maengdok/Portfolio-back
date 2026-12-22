<?php

namespace App\DTO;

use App\DTO\I18n\ServiceOptionI18nDTO;
use App\DTO\Trait\UniqueLocalesTrait;
use App\Enum\ServiceOptionKind;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class ServiceOptionDTO
{
    use UniqueLocalesTrait;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Choice(callback: [ServiceOptionKind::class, 'values'], message: 'service_option.kind.invalid')]
    public ?string $kind = null;

    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'service_option.code.invalid')]
    #[Assert\Length(max: 64)]
    public ?string $code = null;

    #[Assert\Range(min: 0, max: 1000000, notInRangeMessage: 'service_option.price.invalid')]
    public ?int $price = null;

    #[Assert\Range(min: 0, max: 520, notInRangeMessage: 'service_option.weeks.invalid')]
    public int|float|null $weeks = null;

    #[Assert\Range(min: 0.01, max: 9.99, notInRangeMessage: 'service_option.multiplier.invalid')]
    public int|float|null $multiplier = null;

    #[Assert\Range(min: 0.01, max: 9.99, notInRangeMessage: 'service_option.weeks_factor.invalid')]
    public int|float|null $weeksFactor = null;

    public bool $isExample = false;

    public bool $isActive = true;

    #[Assert\Range(min: 0, max: 1000)]
    public int $position = 0;

    /** @var ServiceOptionI18nDTO[] */
    #[Assert\NotBlank(groups: ['create', 'update'])]
    #[Assert\Valid]
    public ?array $i18n = [];

    public static function requiredFields(?string $kind): array
    {
        return match (ServiceOptionKind::tryFrom((string) $kind)) {
            ServiceOptionKind::Type, ServiceOptionKind::Feature => ['price', 'weeks'],
            ServiceOptionKind::Complexity => ['multiplier'],
            ServiceOptionKind::Delay => ['multiplier', 'weeksFactor'],
            null => [],
        };
    }

    #[Assert\Callback]
    public function validateByKind(ExecutionContextInterface $context): void
    {
        $required = self::requiredFields($this->kind);

        foreach (['price', 'weeks', 'multiplier', 'weeksFactor'] as $field) {
            $inUse = in_array($field, $required, true);

            if ($inUse && $this->{$field} === null) {
                $context->buildViolation('service_option.field_required')->atPath($field)->addViolation();
            }

            if (!$inUse && $required !== [] && $this->{$field} !== null) {
                $context->buildViolation('service_option.field_not_allowed')->atPath($field)->addViolation();
            }
        }
    }
}
