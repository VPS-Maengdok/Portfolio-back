<?php

namespace App\Enum;

enum ContractType: string
{
    case Permanent = 'permanent';
    case FixedTerm = 'fixed_term';
    case Freelance = 'freelance';
    case Internship = 'internship';
    case Apprenticeship = 'apprenticeship';

    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
