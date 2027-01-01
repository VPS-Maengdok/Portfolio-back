<?php

namespace App\Tests\Serializer;

use App\Entity\Country;
use App\Enum\VisaType;
use App\Serializer\CountrySerializer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

final class CountrySerializerTest extends TestCase
{
    private function serializer(): CountrySerializer
    {
        return new CountrySerializer(new IdentityTranslator());
    }

    public function testACountryWithoutVisaTypeExposesNull(): void
    {
        $data = $this->serializer()->details((new Country())->setShortened('FR'));

        self::assertArrayHasKey('visaType', $data);
        self::assertNull($data['visaType']);
        self::assertNull($data['visaTypeLabel']);
    }

    public function testEveryVisaTypeExposesItsValueAndLabelKeyOnEveryVariant(): void
    {
        $serializer = $this->serializer();

        foreach (VisaType::cases() as $case) {
            $country = (new Country())->setShortened('KR')->setVisaType($case);

            foreach ([$serializer->details($country), $serializer->create($country), $serializer->update($country), $serializer->list([$country])[0]] as $data) {
                self::assertSame($case->value, $data['visaType']);
                self::assertSame('visa_type.' . $case->value, $data['visaTypeLabel']);
            }
        }
    }
}
