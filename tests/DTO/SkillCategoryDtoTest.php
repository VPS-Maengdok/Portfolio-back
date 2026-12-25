<?php

namespace App\Tests\DTO;

use App\DTO\CurriculumDTO;
use App\DTO\I18n\SkillCategoryI18nDTO;
use App\DTO\SkillCategoryDTO;
use App\Enum\ContractType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SkillCategoryDtoTest extends KernelTestCase
{
    private const CREATE = ['Default', 'create'];

    private function category(?string $code, array $locales = [1]): SkillCategoryDTO
    {
        $dto = new SkillCategoryDTO();
        $dto->code = $code;
        $dto->i18n = array_map(function (int $locale): SkillCategoryI18nDTO {
            $translation = new SkillCategoryI18nDTO();
            $translation->label = 'Example';
            $translation->locale = $locale;

            return $translation;
        }, $locales);

        return $dto;
    }

    private function messages(object $dto): array
    {
        $messages = [];

        foreach (static::getContainer()->get('validator')->validate($dto, null, self::CREATE) as $violation) {
            $messages[$violation->getPropertyPath()] = $violation->getMessageTemplate();
        }

        return $messages;
    }

    public function testValidCategoryPasses(): void
    {
        self::assertSame([], $this->messages($this->category('back-end', [1, 2])));
    }

    public static function badCodes(): iterable
    {
        yield 'uppercase' => ['Backend'];
        yield 'space' => ['back end'];
        yield 'double hyphen' => ['back--end'];
        yield 'slash' => ['back/end'];
    }

    #[DataProvider('badCodes')]
    public function testInvalidCodeIsRefused(string $code): void
    {
        self::assertSame('skill_category.code.invalid', $this->messages($this->category($code))['code']);
    }

    public function testDuplicateLocaleIsRefused(): void
    {
        self::assertContains('i18n.duplicate_locale', $this->messages($this->category('back-end', [1, 1])));
    }

    public function testContractTypeAcceptsEveryEnumValue(): void
    {
        foreach (ContractType::values() as $value) {
            $dto = new CurriculumDTO();
            $dto->contractType = $value;

            self::assertArrayNotHasKey('contractType', $this->messages($dto), $value);
        }

        self::assertCount(5, ContractType::cases());
    }

    public function testContractTypeRefusesAnUnknownValue(): void
    {
        $dto = new CurriculumDTO();
        $dto->contractType = 'volunteer';

        self::assertSame('curriculum.contract_type.invalid', $this->messages($dto)['contractType']);
    }
}
