<?php

namespace App\Service\Quote;

use App\Entity\ServiceOption;
use App\Enum\ServiceOptionKind;
use App\Repository\ServiceOptionRepository;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class QuoteEstimateService
{
    private const CENTS_PER_EURO = 100;
    private const STEP_CENTS = 5000;
    private const LOW_NUMERATOR = 10;
    private const HIGH_NUMERATOR = 12;

    public function __construct(
        private readonly ServiceOptionRepository $serviceOptionRepository,
        private readonly CatalogHasher $catalogHasher
    ) {}

    public function estimate(string $type, string $complexity, string $delay, array $features, int $localeId): QuoteEstimate
    {
        $features = array_values(array_unique($features));
        $codes = array_merge([$type, $complexity, $delay], $features);
        $catalog = $this->index($this->serviceOptionRepository->findActiveByCodes($localeId, $codes));

        $typeOption = $this->pick($catalog, ServiceOptionKind::Type, $type);
        $complexityOption = $this->pick($catalog, ServiceOptionKind::Complexity, $complexity);
        $delayOption = $this->pick($catalog, ServiceOptionKind::Delay, $delay);
        $featureOptions = array_map(fn (string $code) => $this->pick($catalog, ServiceOptionKind::Feature, $code), $features);

        $selected = array_merge([$typeOption], $featureOptions);
        $this->assertComplete($selected, [$complexityOption], [$delayOption]);

        $cents = 0;
        $weeks = 0;
        foreach ($selected as $option) {
            $cents += $option->getPrice() * self::CENTS_PER_EURO;
            $weeks += self::hundredths($option->getWeeks());
        }

        $complexityHundredths = self::hundredths($complexityOption->getMultiplier());
        $delayHundredths = self::hundredths($delayOption->getMultiplier());
        $factorHundredths = self::hundredths($delayOption->getWeeksFactor());

        $scaled = $cents * $complexityHundredths * $delayHundredths;
        $low = self::ceilDiv($scaled * self::LOW_NUMERATOR, 100000 * self::STEP_CENTS) * self::STEP_CENTS;
        $high = max($low, self::roundDiv($scaled * self::HIGH_NUMERATOR, 100000 * self::STEP_CENTS) * self::STEP_CENTS);

        $complexityWeight = 450 + 2 * ($complexityHundredths - 90);
        $weeksScaled = $weeks * $complexityWeight * $factorHundredths;
        $weeksMin = max(1, self::roundDiv($weeksScaled * 85, 500000000));
        $weeksMax = max(2, self::ceilDiv($weeksScaled * 12, 50000000));

        $lines = array_merge(
            array_map(fn (ServiceOption $option) => $this->line($option, true), [$typeOption]),
            array_map(fn (ServiceOption $option) => $this->line($option, true), $featureOptions),
            [$this->line($complexityOption, false), $this->line($delayOption, false)]
        );

        return new QuoteEstimate($low, $high, $weeksMin, $weeksMax, $lines, $this->catalogHasher->hash($this->serviceOptionRepository->findAllActive()));
    }

    public static function hundredths(string $decimal): int
    {
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '0');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    public static function roundDiv(int $numerator, int $denominator): int
    {
        return intdiv(2 * $numerator + $denominator, 2 * $denominator);
    }

    public static function ceilDiv(int $numerator, int $denominator): int
    {
        return intdiv($numerator + $denominator - 1, $denominator);
    }

    private function index(array $options): array
    {
        $catalog = [];
        foreach ($options as $option) {
            $catalog[$option->getKind()->value . ':' . $option->getCode()] = $option;
        }

        return $catalog;
    }

    private function pick(array $catalog, ServiceOptionKind $kind, string $code): ServiceOption
    {
        return $catalog[$kind->value . ':' . $code] ?? throw new UnprocessableEntityHttpException('quote.option_unavailable');
    }

    private function assertComplete(array $priced, array $multiplied, array $delayed): void
    {
        foreach ($priced as $option) {
            if ($option->getPrice() === null || $option->getWeeks() === null) {
                throw new UnprocessableEntityHttpException('quote.option_unavailable');
            }
        }

        foreach (array_merge($multiplied, $delayed) as $option) {
            if ($option->getMultiplier() === null) {
                throw new UnprocessableEntityHttpException('quote.option_unavailable');
            }
        }

        foreach ($delayed as $option) {
            if ($option->getWeeksFactor() === null) {
                throw new UnprocessableEntityHttpException('quote.option_unavailable');
            }
        }
    }

    private function line(ServiceOption $option, bool $priced): array
    {
        $translation = $option->getI18n()->first();

        return [
            'kind' => $option->getKind()->value,
            'code' => $option->getCode(),
            'label' => $translation ? $translation->getLabel() : null,
            'price' => $priced ? $option->getPrice() * self::CENTS_PER_EURO : null,
            'multiplierHundredths' => $priced ? null : self::hundredths($option->getMultiplier()),
        ];
    }
}
