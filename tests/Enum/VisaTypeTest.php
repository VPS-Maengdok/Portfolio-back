<?php

namespace App\Tests\Enum;

use App\Enum\VisaType;
use PHPUnit\Framework\TestCase;

final class VisaTypeTest extends TestCase
{
    public function testValuesAreTheStoredStrings(): void
    {
        self::assertSame(['required', 'working_holiday', 'student', 'work', 'digital_nomad', 'other'], VisaType::values());
    }

    public function testEveryValueFitsTheColumnAndRoundTrips(): void
    {
        foreach (VisaType::cases() as $case) {
            self::assertLessThanOrEqual(32, strlen($case->value));
            self::assertSame($case, VisaType::from($case->value));
        }
    }

    public function testAnUnknownValueIsNotAMember(): void
    {
        self::assertNull(VisaType::tryFrom('tourist'));
    }
}
