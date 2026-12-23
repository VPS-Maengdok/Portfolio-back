<?php

namespace App\Service\Quote;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

final class QuotePayloadGuard
{
    public function __construct(private readonly TranslatorInterface $translator) {}

    public function assertKnownFields(array $payload, array $allowed, object $subject, string $prefix = ''): void
    {
        $unknown = array_values(array_diff(array_map('strval', array_keys($payload)), $allowed));

        if ($unknown === []) {
            return;
        }

        $violations = new ConstraintViolationList();
        foreach ($unknown as $field) {
            $violations->add(new ConstraintViolation(
                $this->translator->trans('quote.fields.unknown', ['%field%' => $field]),
                'quote.fields.unknown',
                ['%field%' => $field],
                $subject,
                $prefix . $field,
                null
            ));
        }

        throw new UnprocessableEntityHttpException('error.validation_failed', new ValidationFailedException($subject, $violations));
    }
}
