<?php

namespace App\Tests\DTO;

use App\DTO\QuoteEstimateDTO;
use App\DTO\QuoteRequestDTO;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class QuoteRequestDtoTest extends KernelTestCase
{
    private function selection(): QuoteEstimateDTO
    {
        $selection = new QuoteEstimateDTO();
        $selection->type = 'example-type';
        $selection->complexity = 'example-complexity';
        $selection->delay = 'example-delay';

        return $selection;
    }

    private function dto(string $type, array $fields = []): QuoteRequestDTO
    {
        $dto = new QuoteRequestDTO();
        $dto->type = $type;
        $dto->name = 'Example Name';
        $dto->email = 'example@example.com';
        $dto->message = 'Example message';
        $dto->locale = 'en';
        $dto->consent = true;
        $dto->consentVersion = 'example-v1';
        $dto->formToken = 'example-token';

        if ($type === 'detailed') {
            $dto->selection = $this->selection();
            $dto->catalogHash = str_repeat('a', 64);
        }

        foreach ($fields as $name => $value) {
            $dto->{$name} = $value;
        }

        return $dto;
    }

    private function violations(QuoteRequestDTO $dto): array
    {
        $found = [];
        foreach (static::getContainer()->get('validator')->validate($dto) as $violation) {
            $found[$violation->getPropertyPath()][] = $violation->getMessageTemplate();
        }

        return $found;
    }

    public function testValidRequestsHaveNoViolation(): void
    {
        self::assertSame([], $this->violations($this->dto('detailed')));
        self::assertSame([], $this->violations($this->dto('question')));
    }

    public function testConsentMustBeTrue(): void
    {
        self::assertSame(['quote.consent.required'], $this->violations($this->dto('question', ['consent' => false]))['consent']);
    }

    public function testConsentVersionIsRequiredAndBounded(): void
    {
        self::assertArrayHasKey('consentVersion', $this->violations($this->dto('question', ['consentVersion' => null])));
        self::assertArrayHasKey('consentVersion', $this->violations($this->dto('question', ['consentVersion' => str_repeat('v', 33)])));
    }

    public function testTypeMustBeKnown(): void
    {
        self::assertArrayHasKey('type', $this->violations($this->dto('other')));
    }

    public function testContactFieldsAreValidated(): void
    {
        $violations = $this->violations($this->dto('question', [
            'name' => str_repeat('n', 121),
            'email' => 'not-an-email',
            'message' => str_repeat('m', 5001),
            'locale' => 'de',
        ]));

        self::assertSame(['quote.name.invalid'], $violations['name']);
        self::assertSame(['quote.email.invalid'], $violations['email']);
        self::assertSame(['quote.message.invalid'], $violations['message']);
        self::assertSame(['quote.locale.invalid'], $violations['locale']);
    }

    public function testDetailedRequestNeedsASelectionAndAHash(): void
    {
        $violations = $this->violations($this->dto('detailed', ['selection' => null, 'catalogHash' => null]));

        self::assertSame(['quote.selection.required'], $violations['selection']);
        self::assertSame(['quote.catalog_hash.required'], $violations['catalogHash']);
    }

    public function testQuestionRefusesASelectionAndAHash(): void
    {
        $violations = $this->violations($this->dto('question', ['selection' => $this->selection(), 'catalogHash' => str_repeat('a', 64)]));

        self::assertSame(['quote.selection.not_allowed'], $violations['selection']);
        self::assertSame(['quote.catalog_hash.not_allowed'], $violations['catalogHash']);
    }

    public function testSelectionIsValidated(): void
    {
        $selection = $this->selection();
        $selection->type = 'Not Valid';

        self::assertArrayHasKey('selection.type', $this->violations($this->dto('detailed', ['selection' => $selection])));
    }

    public function testHoneypotDetection(): void
    {
        self::assertFalse($this->dto('question')->isHoneypotFilled());
        self::assertFalse($this->dto('question', ['website' => '  '])->isHoneypotFilled());
        self::assertTrue($this->dto('question', ['website' => 'https://example.com'])->isHoneypotFilled());
    }
}
