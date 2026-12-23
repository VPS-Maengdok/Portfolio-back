<?php

namespace App\Tests\DTO;

use App\DTO\QuoteEstimateDTO;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class QuoteEstimateDtoTest extends KernelTestCase
{
    private function dto(array $fields = []): QuoteEstimateDTO
    {
        $dto = new QuoteEstimateDTO();
        $dto->type = 'example-type';
        $dto->complexity = 'example-complexity';
        $dto->delay = 'example-delay';

        foreach ($fields as $name => $value) {
            $dto->{$name} = $value;
        }

        return $dto;
    }

    private function templates(QuoteEstimateDTO $dto): array
    {
        $templates = [];
        foreach (static::getContainer()->get('validator')->validate($dto) as $violation) {
            $templates[] = $violation->getMessageTemplate();
        }

        return $templates;
    }

    public function testValidPayloadHasNoViolation(): void
    {
        self::assertSame([], $this->templates($this->dto(['features' => ['example-a', 'example-b']])));
    }

    public function testMissingFieldsAreRejected(): void
    {
        self::assertNotSame([], $this->templates($this->dto(['type' => null])));
        self::assertNotSame([], $this->templates($this->dto(['complexity' => ''])));
        self::assertNotSame([], $this->templates($this->dto(['delay' => null])));
    }

    public function testMalformedCodesAreRejected(): void
    {
        self::assertContains('quote.code.invalid', $this->templates($this->dto(['type' => 'Not Valid'])));
        self::assertContains('quote.code.invalid', $this->templates($this->dto(['features' => ['ok', 'Bad_Code']])));
    }

    public function testDuplicatedFeaturesAreRejected(): void
    {
        self::assertContains('quote.features.duplicate', $this->templates($this->dto(['features' => ['example-a', 'example-a']])));
    }

    public function testTooManyFeaturesAreRejected(): void
    {
        $features = array_map(fn (int $index) => 'example-' . $index, range(1, 51));

        self::assertContains('quote.features.too_many', $this->templates($this->dto(['features' => $features])));
    }
}
