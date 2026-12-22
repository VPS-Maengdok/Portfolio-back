<?php

namespace App\Serializer;

use App\Entity\ServiceOffer;

final class ServiceOfferSerializer extends Serializer
{
    public function list(array $offers, ?int $localeId = null): array
    {
        return array_map(fn (ServiceOffer $offer) => $this->details($offer, false, $localeId), $offers);
    }

    public function details(ServiceOffer $offer, ?bool $everyLocale = false, ?int $localeId = null): array
    {
        return [
            'id' => $offer->getId(),
            'priceFrom' => $offer->getPriceFrom(),
            'period' => $offer->getPeriod(),
            'isHighlighted' => $offer->isHighlighted(),
            'isExample' => $offer->isExample(),
            'isActive' => $offer->isActive(),
            'position' => $offer->getPosition(),
            'i18n' => $everyLocale ?
                $this->i18nComplete($offer->getI18n()->toArray(), ['items']) :
                $this->i18n($offer->getI18n(), ['items'], $localeId),
        ];
    }

    public function create(ServiceOffer $offer): array
    {
        return $this->details($offer, true);
    }

    public function update(ServiceOffer $offer): array
    {
        return $this->details($offer, true);
    }
}
