<?php

namespace App\Enum;

enum VisaType: string
{
    case Required = 'required';
    case WorkingHoliday = 'working_holiday';
    case Student = 'student';
    case Work = 'work';
    case DigitalNomad = 'digital_nomad';
    case Other = 'other';

    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
