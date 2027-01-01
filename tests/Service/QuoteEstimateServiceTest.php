<?php

namespace App\Tests\Service;

use App\Entity\ServiceOption;
use App\Enum\ServiceOptionKind;
use App\Repository\ServiceOptionRepository;
use App\Service\Quote\CatalogHasher;
use App\Service\Quote\QuoteEstimateService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class QuoteEstimateServiceTest extends TestCase
{
    private function priced(ServiceOptionKind $kind, string $code, ?int $price, ?string $weeks): ServiceOption
    {
        return (new ServiceOption())->setKind($kind)->setCode($code)->setPrice($price)->setWeeks($weeks)->setIsExample(true);
    }

    private function complexity(string $multiplier): ServiceOption
    {
        return (new ServiceOption())->setKind(ServiceOptionKind::Complexity)->setCode('example-complexity')->setMultiplier($multiplier);
    }

    private function delay(string $multiplier, string $factor): ServiceOption
    {
        return (new ServiceOption())->setKind(ServiceOptionKind::Delay)->setCode('example-delay')->setMultiplier($multiplier)->setWeeksFactor($factor);
    }

    private function service(array $options): QuoteEstimateService
    {
        $repository = $this->createMock(ServiceOptionRepository::class);
        $repository->method('findActiveByCodes')->willReturn($options);

        return new QuoteEstimateService($repository, new CatalogHasher());
    }

    public function testWorkedExampleOfTheMockup(): void
    {
        $service = $this->service([
            $this->priced(ServiceOptionKind::Type, 'example-type', 3000, '4.00'),
            $this->priced(ServiceOptionKind::Feature, 'example-feature', 600, '1.50'),
            $this->complexity('1.35'),
            $this->delay('1.15', '0.80'),
        ]);

        $estimate = $service->estimate('example-type', 'example-complexity', 'example-delay', ['example-feature'], 1);

        self::assertSame(560000, $estimate->low);
        self::assertSame(670000, $estimate->high);
        self::assertSame(4, $estimate->weeksMin);
        self::assertSame(6, $estimate->weeksMax);
        self::assertSame(['type', 'feature', 'complexity', 'delay'], array_column($estimate->lines, 'kind'));
        self::assertSame(300000, $estimate->lines[0]['price']);
        self::assertSame(60000, $estimate->lines[1]['price']);
        self::assertSame(135, $estimate->lines[2]['multiplierHundredths']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $estimate->catalogHash);
        self::assertSame(115, $estimate->lines[3]['multiplierHundredths']);
        self::assertNull($estimate->lines[0]['multiplierHundredths']);
        self::assertNull($estimate->lines[2]['price']);
    }

    public function testExactStepAmountKeepsTheSameLowBound(): void
    {
        $service = $this->service([
            $this->priced(ServiceOptionKind::Type, 'example-type', 2250, '1.00'),
            $this->complexity('1.00'),
            $this->delay('1.00', '1.00'),
        ]);

        $estimate = $service->estimate('example-type', 'example-complexity', 'example-delay', [], 1);

        self::assertSame(225000, $estimate->low);
        self::assertSame(270000, $estimate->high);
        self::assertSame(0, $estimate->low % 5000);
        self::assertSame(0, $estimate->high % 5000);
    }

    public function testExactMultipleOfFiftyEurosKeepsTheLowAtTheComputedAmount(): void
    {
        $service = $this->service([
            $this->priced(ServiceOptionKind::Type, 'example-type', 10000, '1.00'),
            $this->complexity('1.00'),
            $this->delay('1.00', '1.00'),
        ]);

        $estimate = $service->estimate('example-type', 'example-complexity', 'example-delay', [], 1);

        self::assertSame(1000000, $estimate->low);
        self::assertSame(1200000, $estimate->high);
    }

    public function testLowIsRoundedUpNeverBelowTheComputedAmount(): void
    {
        $service = $this->service([
            $this->priced(ServiceOptionKind::Type, 'example-type', 7230, '1.00'),
            $this->complexity('1.00'),
            $this->delay('1.00', '1.00'),
        ]);

        $estimate = $service->estimate('example-type', 'example-complexity', 'example-delay', [], 1);

        self::assertSame(725000, $estimate->low);
        self::assertSame(870000, $estimate->high);
    }

    public function testLowIsNeverBelowTheComputedAmountEvenForASingleEuro(): void
    {
        $service = $this->service([
            $this->priced(ServiceOptionKind::Type, 'example-type', 1, '1.00'),
            $this->complexity('1.00'),
            $this->delay('1.00', '1.00'),
        ]);

        $estimate = $service->estimate('example-type', 'example-complexity', 'example-delay', [], 1);

        self::assertSame(5000, $estimate->low);
        self::assertSame(5000, $estimate->high);
    }

    #[DataProvider('rangeCases')]
    public function testRangeNeverUndercutsTheComputedAmount(int $price, string $complexity, string $delay, int $computedCents, int $low, int $high): void
    {
        $service = $this->service([
            $this->priced(ServiceOptionKind::Type, 'example-type', $price, '1.00'),
            $this->complexity($complexity),
            $this->delay($delay, '1.00'),
        ]);

        $estimate = $service->estimate('example-type', 'example-complexity', 'example-delay', [], 1);

        self::assertSame($low, $estimate->low);
        self::assertSame($high, $estimate->high);
        self::assertGreaterThanOrEqual($computedCents, $estimate->low);
        self::assertGreaterThanOrEqual($estimate->low, $estimate->high);
    }

    public static function rangeCases(): iterable
    {
        yield 'round amount' => [10000, '1.00', '1.00', 1000000, 1000000, 1200000];
        yield 'one euro above a step' => [7201, '1.00', '1.00', 720100, 725000, 865000];
        yield 'mockup amount' => [3600, '1.35', '1.15', 558900, 560000, 670000];
        yield 'fixtures amount' => [8100, '1.35', '1.15', 1257525, 1260000, 1510000];
        yield 'cheaper complexity' => [1000, '0.90', '1.00', 90000, 90000, 110000];
        yield 'tiny amount' => [1, '1.00', '1.00', 100, 5000, 5000];
        yield 'zero amount' => [0, '1.00', '1.00', 0, 0, 0];
    }

    public function testDurationsHaveAFloor(): void
    {
        $service = $this->service([
            $this->priced(ServiceOptionKind::Type, 'example-type', 0, '0.00'),
            $this->complexity('1.00'),
            $this->delay('1.00', '1.00'),
        ]);

        $estimate = $service->estimate('example-type', 'example-complexity', 'example-delay', [], 1);

        self::assertSame(0, $estimate->low);
        self::assertSame(0, $estimate->high);
        self::assertSame(1, $estimate->weeksMin);
        self::assertSame(2, $estimate->weeksMax);
    }

    public function testDuplicatedFeaturesAreCountedOnce(): void
    {
        $service = $this->service([
            $this->priced(ServiceOptionKind::Type, 'example-type', 1000, '1.00'),
            $this->priced(ServiceOptionKind::Feature, 'example-feature', 500, '1.00'),
            $this->complexity('1.00'),
            $this->delay('1.00', '1.00'),
        ]);

        $once = $service->estimate('example-type', 'example-complexity', 'example-delay', ['example-feature'], 1);
        $twice = $service->estimate('example-type', 'example-complexity', 'example-delay', ['example-feature', 'example-feature'], 1);

        self::assertSame($once->low, $twice->low);
        self::assertSame($once->high, $twice->high);
        self::assertCount(4, $twice->lines);
    }

    public function testKindsAreNotInterchangeable(): void
    {
        $service = $this->service([
            $this->priced(ServiceOptionKind::Feature, 'example-type', 500, '1.00'),
            $this->complexity('1.00'),
            $this->delay('1.00', '1.00'),
        ]);

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage('quote.option_unavailable');

        $service->estimate('example-type', 'example-complexity', 'example-delay', [], 1);
    }

    public function testUnknownFeatureIsRejected(): void
    {
        $service = $this->service([
            $this->priced(ServiceOptionKind::Type, 'example-type', 500, '1.00'),
            $this->complexity('1.00'),
            $this->delay('1.00', '1.00'),
        ]);

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage('quote.option_unavailable');

        $service->estimate('example-type', 'example-complexity', 'example-delay', ['example-missing'], 1);
    }

    public function testOptionWithoutPriceIsRejected(): void
    {
        $service = $this->service([
            $this->priced(ServiceOptionKind::Type, 'example-type', null, '1.00'),
            $this->complexity('1.00'),
            $this->delay('1.00', '1.00'),
        ]);

        $this->expectException(UnprocessableEntityHttpException::class);

        $service->estimate('example-type', 'example-complexity', 'example-delay', [], 1);
    }

    public function testDelayWithoutFactorIsRejected(): void
    {
        $delay = (new ServiceOption())->setKind(ServiceOptionKind::Delay)->setCode('example-delay')->setMultiplier('1.00');
        $service = $this->service([
            $this->priced(ServiceOptionKind::Type, 'example-type', 500, '1.00'),
            $this->complexity('1.00'),
            $delay,
        ]);

        $this->expectException(UnprocessableEntityHttpException::class);

        $service->estimate('example-type', 'example-complexity', 'example-delay', [], 1);
    }

    #[DataProvider('decimals')]
    public function testHundredthsParsesDecimalStrings(string $decimal, int $expected): void
    {
        self::assertSame($expected, QuoteEstimateService::hundredths($decimal));
    }

    public static function decimals(): iterable
    {
        yield 'two decimals' => ['1.35', 135];
        yield 'one decimal' => ['0.5', 50];
        yield 'integer' => ['3', 300];
        yield 'zero' => ['0.00', 0];
        yield 'maximum' => ['9.99', 999];
    }

    public function testIntegerRoundingHelpers(): void
    {
        self::assertSame(1, QuoteEstimateService::roundDiv(1, 2));
        self::assertSame(0, QuoteEstimateService::roundDiv(1, 3));
        self::assertSame(2, QuoteEstimateService::roundDiv(5, 3));
        self::assertSame(0, QuoteEstimateService::ceilDiv(0, 7));
        self::assertSame(1, QuoteEstimateService::ceilDiv(1, 7));
        self::assertSame(1, QuoteEstimateService::ceilDiv(7, 7));
        self::assertSame(2, QuoteEstimateService::ceilDiv(8, 7));
    }
}
