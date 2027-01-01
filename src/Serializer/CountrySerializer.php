<?php

namespace App\Serializer;

use App\Entity\Country;
use App\Enum\VisaType;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CountrySerializer extends Serializer
{
    public function __construct(private readonly TranslatorInterface $translator) {}

    public function list(array $countries, ?int $localeId = null): array
    {
        return array_map(function ($country) use ($localeId) {
            return $this->details($country, false, $localeId);
        }, $countries);
    }

    public function details(
        Country $country,
        ?bool $everyLocale = false,
        ?int $localeId = null,
    ): array {
        $visaType = $country->getVisaType();

        return [
            'id' => $country->getId(),
            'shortened' => $country?->getShortened(),
            'visaType' => $visaType?->value,
            'visaTypeLabel' => $visaType === null ? null : $this->visaTypeLabel($visaType),
            'i18n' => $everyLocale ?
                $this->i18nComplete($country->getI18n()->toArray()) :
                $this->i18n($country->getI18n(), [], $localeId),
        ];
    }

    public function create(Country $country): array
    {
        return $this->details($country, true);
    }

    public function update(Country $country): array
    {
        return $this->details($country, true);
    }

    private function visaTypeLabel(VisaType $type): string
    {
        return match ($type) {
            VisaType::Required => $this->translator->trans('visa_type.required'),
            VisaType::WorkingHoliday => $this->translator->trans('visa_type.working_holiday'),
            VisaType::Student => $this->translator->trans('visa_type.student'),
            VisaType::Work => $this->translator->trans('visa_type.work'),
            VisaType::DigitalNomad => $this->translator->trans('visa_type.digital_nomad'),
            VisaType::Other => $this->translator->trans('visa_type.other'),
        };
    }
}
