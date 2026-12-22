<?php

namespace App\Tests\DTO;

use App\DTO\I18n\ServiceOptionI18nDTO;
use App\DTO\ServiceOfferDTO;
use App\DTO\ServiceOptionDTO;
use App\Service\ServiceOptionService;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ServiceOptionDtoTest extends KernelTestCase
{
    private const CREATE = ['Default', 'create'];

    private function option(string $kind, array $fields): ServiceOptionDTO
    {
        $dto = new ServiceOptionDTO();
        $dto->kind = $kind;
        $dto->code = 'example-code';
        $translation = new ServiceOptionI18nDTO();
        $translation->label = 'Example';
        $translation->locale = 1;
        $dto->i18n = [$translation];

        foreach ($fields as $name => $value) {
            $dto->{$name} = $value;
        }

        return $dto;
    }

    private function messages(object $dto): array
    {
        $violations = static::getContainer()->get('validator')->validate($dto, null, self::CREATE);
        $messages = [];

        foreach ($violations as $violation) {
            $messages[$violation->getPropertyPath()] = $violation->getMessageTemplate();
        }

        return $messages;
    }

    public static function validOptions(): iterable
    {
        yield 'type' => ['type', ['price' => 1500, 'weeks' => 3]];
        yield 'feature' => ['feature', ['price' => 600, 'weeks' => 0.5]];
        yield 'complexity' => ['complexity', ['multiplier' => 1.35]];
        yield 'delay' => ['delay', ['multiplier' => 1.15, 'weeksFactor' => 0.8]];
    }

    #[DataProvider('validOptions')]
    public function testEveryKindAcceptsItsOwnFields(string $kind, array $fields): void
    {
        self::assertSame([], $this->messages($this->option($kind, $fields)));
    }

    public static function missingFields(): iterable
    {
        yield 'type without price' => ['type', ['weeks' => 3], 'price'];
        yield 'type without weeks' => ['type', ['price' => 1500], 'weeks'];
        yield 'feature without price' => ['feature', ['weeks' => 1], 'price'];
        yield 'complexity without multiplier' => ['complexity', [], 'multiplier'];
        yield 'delay without factor' => ['delay', ['multiplier' => 1.15], 'weeksFactor'];
        yield 'delay without multiplier' => ['delay', ['weeksFactor' => 0.8], 'multiplier'];
    }

    #[DataProvider('missingFields')]
    public function testARequiredFieldIsReportedWithAKey(string $kind, array $fields, string $missing): void
    {
        self::assertSame('service_option.field_required', $this->messages($this->option($kind, $fields))[$missing] ?? null);
    }

    public function testAFieldOfAnotherKindIsRejected(): void
    {
        $messages = $this->messages($this->option('complexity', ['multiplier' => 1, 'price' => 100]));

        self::assertSame('service_option.field_not_allowed', $messages['price'] ?? null);
    }

    public function testUnknownKindAndBadCodeAreRejected(): void
    {
        $dto = $this->option('unknown', []);
        $dto->code = 'Bad Code';
        $messages = $this->messages($dto);

        self::assertSame('service_option.kind.invalid', $messages['kind'] ?? null);
        self::assertSame('service_option.code.invalid', $messages['code'] ?? null);
    }

    public function testOutOfRangeValuesAreRejected(): void
    {
        $messages = $this->messages($this->option('delay', ['multiplier' => 0, 'weeksFactor' => 12]));
        $priceMessages = $this->messages($this->option('type', ['price' => -1, 'weeks' => 1]));

        self::assertSame('service_option.multiplier.invalid', $messages['multiplier'] ?? null);
        self::assertSame('service_option.weeks_factor.invalid', $messages['weeksFactor'] ?? null);
        self::assertSame('service_option.price.invalid', $priceMessages['price'] ?? null);
    }

    public function testAnOfferNeedsAPriceAndAKnownPeriod(): void
    {
        $messages = $this->messages(new ServiceOfferDTO());

        self::assertArrayHasKey('priceFrom', $messages);
        self::assertArrayHasKey('i18n', $messages);

        $dto = new ServiceOfferDTO();
        $dto->priceFrom = 600;
        $dto->period = 'year';

        self::assertSame('service_offer.period.invalid', $this->messages($dto)['period'] ?? null);
    }

    public function testTheSameLocaleTwiceIsRejectedAndDistinctLocalesPass(): void
    {
        $first = new ServiceOptionI18nDTO();
        $first->label = 'One';
        $first->locale = 1;
        $second = new ServiceOptionI18nDTO();
        $second->label = 'Two';
        $second->locale = 2;
        $third = clone $first;

        $distinct = $this->option('complexity', ['multiplier' => 1]);
        $distinct->i18n = [$first, $second];
        self::assertSame([], $this->messages($distinct));

        $repeated = $this->option('complexity', ['multiplier' => 1]);
        $repeated->i18n = [$first, $second, $third];
        self::assertSame('i18n.duplicate_locale', $this->messages($repeated)['i18n[2].locale'] ?? null);
    }

    public function testDecimalIsStoredWithTwoDigits(): void
    {
        self::assertSame('1.50', ServiceOptionService::decimal(1.5));
        self::assertSame('2.00', ServiceOptionService::decimal(2));
        self::assertNull(ServiceOptionService::decimal(null));
    }
}
