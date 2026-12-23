<?php

namespace App\Serializer;

use App\Entity\ServiceOption;

final class ServiceOptionSerializer extends Serializer
{
    public function list(array $options, ?int $localeId = null): array
    {
        return array_map(fn (ServiceOption $option) => $this->details($option, false, $localeId), $options);
    }

    public function details(ServiceOption $option, ?bool $everyLocale = false, ?int $localeId = null): array
    {
        return [
            'id' => $option->getId(),
            'kind' => $option->getKind()->value,
            'code' => $option->getCode(),
            'price' => $option->getPrice(),
            'weeks' => $this->number($option->getWeeks()),
            'multiplier' => $this->number($option->getMultiplier()),
            'weeksFactor' => $this->number($option->getWeeksFactor()),
            'isExample' => $option->isExample(),
            'isActive' => $option->isActive(),
            'position' => $option->getPosition(),
            'i18n' => $everyLocale ?
                $this->i18nComplete($option->getI18n()->toArray(), ['description']) :
                $this->i18n($option->getI18n(), ['description'], $localeId),
        ];
    }

    public function create(ServiceOption $option): array
    {
        return $this->details($option, true);
    }

    public function update(ServiceOption $option): array
    {
        return $this->details($option, true);
    }

    private function number(?string $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
