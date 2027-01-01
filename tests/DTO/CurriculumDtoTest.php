<?php

namespace App\Tests\DTO;

use App\DTO\CurriculumDTO;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CurriculumDtoTest extends KernelTestCase
{
    private const CREATE = ['Default', 'create'];

    private function paths(CurriculumDTO $dto): array
    {
        $violations = static::getContainer()->get('validator')->validate($dto, null, self::CREATE);

        return array_map(fn ($violation) => $violation->getPropertyPath(), iterator_to_array($violations));
    }

    public function testTheFieldIsNullWhenTheRequestDoesNotSendIt(): void
    {
        self::assertNull((new CurriculumDTO())->freelanceCompanyName);
        self::assertNull((new CurriculumDTO())->normalizedFreelanceCompanyName());
    }

    public function testTheFieldIsNotReportedAsMissing(): void
    {
        self::assertNotContains('freelanceCompanyName', $this->paths(new CurriculumDTO()));
    }

    public function testNullAndValidValuesPassValidation(): void
    {
        $dto = new CurriculumDTO();
        $dto->freelanceCompanyName = str_repeat('a', 255);

        self::assertNotContains('freelanceCompanyName', $this->paths($dto));
    }

    public function testAValueLongerThan255CharactersIsRejected(): void
    {
        $dto = new CurriculumDTO();
        $dto->freelanceCompanyName = str_repeat('a', 256);

        self::assertContains('freelanceCompanyName', $this->paths($dto));
    }

    public static function normalized(): iterable
    {
        yield 'null' => [null, null];
        yield 'empty' => ['', null];
        yield 'spaces' => ['   ', null];
        yield 'tabs and breaks' => ["\t\r\n ", null];
        yield 'non breaking space' => ["\u{00A0}\u{00A0}", null];
        yield 'valid' => ['My own studio', 'My own studio'];
        yield 'padded' => ['  My own studio  ', 'My own studio'];
        yield 'inner spaces kept' => ['My  studio', 'My  studio'];
    }

    #[DataProvider('normalized')]
    public function testBlankValuesBecomeNull(?string $input, ?string $expected): void
    {
        $dto = new CurriculumDTO();
        $dto->freelanceCompanyName = $input;

        self::assertSame($expected, $dto->normalizedFreelanceCompanyName());
    }
}
