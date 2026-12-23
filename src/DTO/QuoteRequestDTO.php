<?php

namespace App\DTO;

use App\Constant\Constant;
use App\Enum\QuoteType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class QuoteRequestDTO
{
    public const FIELDS = ['type', 'name', 'email', 'message', 'locale', 'consent', 'consentVersion', 'formToken', 'website', 'selection', 'catalogHash'];

    #[Assert\NotBlank(message: 'quote.type.invalid')]
    #[Assert\Choice(callback: [QuoteType::class, 'values'], message: 'quote.type.invalid')]
    public ?string $type = null;

    #[Assert\NotBlank(message: 'quote.name.invalid')]
    #[Assert\Length(max: 120, maxMessage: 'quote.name.invalid')]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'quote.email.invalid')]
    #[Assert\Email(message: 'quote.email.invalid')]
    #[Assert\Length(max: 180, maxMessage: 'quote.email.invalid')]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'quote.message.invalid')]
    #[Assert\Length(max: 5000, maxMessage: 'quote.message.invalid')]
    public ?string $message = null;

    #[Assert\NotBlank(message: 'quote.locale.invalid')]
    #[Assert\Choice(choices: Constant::LOCALES, message: 'quote.locale.invalid')]
    public ?string $locale = null;

    #[Assert\IsTrue(message: 'quote.consent.required')]
    public bool $consent = false;

    #[Assert\NotBlank(message: 'quote.consent_version.invalid')]
    #[Assert\Length(max: 32, maxMessage: 'quote.consent_version.invalid')]
    public ?string $consentVersion = null;

    #[Assert\NotBlank(message: 'quote.form_token.required')]
    #[Assert\Length(max: 128, maxMessage: 'quote.form_token.required')]
    public ?string $formToken = null;

    #[Assert\Length(max: 255, maxMessage: 'quote.website.invalid')]
    public ?string $website = null;

    #[Assert\Valid]
    public ?QuoteEstimateDTO $selection = null;

    #[Assert\Regex(pattern: '/^[0-9a-f]{64}$/', message: 'quote.catalog_hash.invalid')]
    public ?string $catalogHash = null;

    #[Assert\Callback]
    public function validateByType(ExecutionContextInterface $context): void
    {
        $type = QuoteType::tryFrom((string) $this->type);

        if ($type === QuoteType::Detailed) {
            if ($this->selection === null) {
                $context->buildViolation('quote.selection.required')->atPath('selection')->addViolation();
            }

            if ($this->catalogHash === null) {
                $context->buildViolation('quote.catalog_hash.required')->atPath('catalogHash')->addViolation();
            }
        }

        if ($type === QuoteType::Question) {
            if ($this->selection !== null) {
                $context->buildViolation('quote.selection.not_allowed')->atPath('selection')->addViolation();
            }

            if ($this->catalogHash !== null) {
                $context->buildViolation('quote.catalog_hash.not_allowed')->atPath('catalogHash')->addViolation();
            }
        }
    }

    public function isHoneypotFilled(): bool
    {
        return trim((string) $this->website) !== '';
    }
}
