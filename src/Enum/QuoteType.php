<?php

namespace App\Enum;

enum QuoteType: string
{
    case Detailed = 'detailed';
    case Question = 'question';

    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
