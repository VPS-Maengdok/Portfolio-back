<?php

namespace App\Tests\DTO;

use App\DTO\CountryDTO;
use App\Enum\VisaType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CountryDtoTest extends KernelTestCase
{
    private function messages(CountryDTO $dto): array
    {
        $messages = [];

        foreach (static::getContainer()->get('validator')->validate($dto, null, ['Default', 'create']) as $violation) {
            $messages[$violation->getPropertyPath()] = $violation->getMessageTemplate();
        }

        return $messages;
    }

    public function testTheVisaTypeIsAbsentByDefault(): void
    {
        self::assertNull((new CountryDTO())->visaType);
        self::assertArrayNotHasKey('visaType', $this->messages(new CountryDTO()));
    }

    public function testNullIsAccepted(): void
    {
        $dto = new CountryDTO();
        $dto->visaType = null;

        self::assertArrayNotHasKey('visaType', $this->messages($dto));
    }

    public function testEveryEnumValueIsAccepted(): void
    {
        foreach (VisaType::values() as $value) {
            $dto = new CountryDTO();
            $dto->visaType = $value;

            self::assertArrayNotHasKey('visaType', $this->messages($dto), $value);
        }
    }

    public function testAnUnknownValueIsRefusedWithAStableKey(): void
    {
        foreach (['tourist', '', 'REQUIRED', 'working holiday'] as $value) {
            $dto = new CountryDTO();
            $dto->visaType = $value;

            self::assertSame('country.visa_type.invalid', $this->messages($dto)['visaType'], $value);
        }
    }
}
