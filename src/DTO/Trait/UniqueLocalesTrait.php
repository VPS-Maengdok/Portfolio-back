<?php

namespace App\DTO\Trait;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

trait UniqueLocalesTrait
{
    #[Assert\Callback]
    public function validateUniqueLocales(ExecutionContextInterface $context): void
    {
        $seen = [];

        foreach ($this->i18n ?? [] as $index => $translation) {
            $locale = $translation->locale ?? null;

            if ($locale === null) {
                continue;
            }

            if (isset($seen[$locale])) {
                $context->buildViolation('i18n.duplicate_locale')->atPath('i18n[' . $index . '].locale')->addViolation();
            }

            $seen[$locale] = true;
        }
    }
}
