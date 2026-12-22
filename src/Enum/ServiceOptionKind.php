<?php

namespace App\Enum;

enum ServiceOptionKind: string
{
    case Type = 'type';
    case Feature = 'feature';
    case Complexity = 'complexity';
    case Delay = 'delay';

    public static function values(): array
    {
        return array_map(static fn (self $kind): string => $kind->value, self::cases());
    }
}
