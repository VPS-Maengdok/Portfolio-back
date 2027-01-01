<?php

namespace App\DataFixtures;

use App\Entity\Locale;
use App\Entity\ServiceOffer;
use App\Entity\ServiceOfferI18n;
use App\Entity\ServiceOption;
use App\Entity\ServiceOptionI18n;
use App\Enum\ServiceOptionKind;
use App\Service\ServiceOptionService;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;

final class ServiceCatalogFixtures extends Fixture implements FixtureGroupInterface
{
    public const GROUP = 'dev';

    public static function getGroups(): array
    {
        return [self::GROUP];
    }

    public function load(ObjectManager $manager): void
    {
        $locales = $this->locales($manager);

        foreach (ServiceCatalogData::offers() as $data) {
            $this->loadOffer($manager, $locales, $data);
        }

        foreach (ServiceCatalogData::options() as $data) {
            $this->loadOption($manager, $locales, $data);
        }

        $manager->flush();
    }

    private function locales(ObjectManager $manager): array
    {
        $locales = [];
        foreach (ServiceCatalogData::LOCALES as $code) {
            $locale = $manager->getRepository(Locale::class)->findOneBy(['shortened' => $code]);
            if (!$locale instanceof Locale) {
                throw new \LogicException(sprintf('The locale "%s" is missing, run the migrations first.', $code));
            }
            $locales[$code] = $locale;
        }

        return $locales;
    }

    private function loadOffer(ObjectManager $manager, array $locales, array $data): void
    {
        $existing = $manager->getRepository(ServiceOfferI18n::class)->findOneBy(['label' => $data['label']['en'], 'locale' => $locales['en']]);
        $offer = $existing?->getServiceOffer() ?? new ServiceOffer();

        $offer
            ->setPriceFrom($data['priceFrom'])
            ->setPeriod($data['period'])
            ->setIsHighlighted($data['isHighlighted'])
            ->setIsExample($data['isExample'])
            ->setIsActive(true)
            ->setPosition($data['position']);
        $manager->persist($offer);

        foreach ($locales as $code => $locale) {
            $translation = null;
            foreach ($offer->getI18n() as $candidate) {
                if ($candidate->getLocale() === $locale) {
                    $translation = $candidate;
                    break;
                }
            }

            if ($translation === null) {
                $translation = (new ServiceOfferI18n())->setLocale($locale);
                $offer->addI18n($translation);
            }

            $translation
                ->setLabel($data['label'][$code])
                ->setItems(array_map(static fn (array $item): string => $item[$code], $data['items']));
            $manager->persist($translation);
        }

        $manager->flush();
    }

    private function loadOption(ObjectManager $manager, array $locales, array $data): void
    {
        $kind = ServiceOptionKind::from($data['kind']);
        $option = $manager->getRepository(ServiceOption::class)->findOneBy(['kind' => $kind, 'code' => $data['code']]) ?? new ServiceOption();

        $option
            ->setKind($kind)
            ->setCode($data['code'])
            ->setPrice($data['price'] ?? null)
            ->setWeeks(self::hundredths($data['weeksHundredths'] ?? null))
            ->setMultiplier(self::hundredths($data['multiplierHundredths'] ?? null))
            ->setWeeksFactor(self::hundredths($data['weeksFactorHundredths'] ?? null))
            ->setIsExample($data['isExample'])
            ->setIsActive(true)
            ->setPosition($data['position']);
        $manager->persist($option);

        foreach ($locales as $code => $locale) {
            $translation = null;
            foreach ($option->getI18n() as $candidate) {
                if ($candidate->getLocale() === $locale) {
                    $translation = $candidate;
                    break;
                }
            }

            if ($translation === null) {
                $translation = (new ServiceOptionI18n())->setLocale($locale);
                $option->addI18n($translation);
            }

            $translation
                ->setLabel($data['label'][$code])
                ->setDescription($data['help'][$code] ?? null);
            $manager->persist($translation);
        }

        $manager->flush();
    }

    private static function hundredths(?int $value): ?string
    {
        return ServiceOptionService::decimal($value === null ? null : $value / 100);
    }
}
