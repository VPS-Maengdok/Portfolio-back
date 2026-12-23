<?php

namespace App\Service\Quote;

use App\Entity\ServiceOption;

final class CatalogHasher
{
    public function hash(iterable $options): string
    {
        $rows = [];

        foreach ($options as $option) {
            if (!$option->isActive()) {
                continue;
            }

            $rows[] = [
                $option->getKind()->value,
                $option->getCode(),
                $option->getPrice(),
                $option->getWeeks() === null ? null : QuoteEstimateService::hundredths($option->getWeeks()),
                $option->getMultiplier() === null ? null : QuoteEstimateService::hundredths($option->getMultiplier()),
                $option->getWeeksFactor() === null ? null : QuoteEstimateService::hundredths($option->getWeeksFactor()),
            ];
        }

        usort($rows, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }
}
