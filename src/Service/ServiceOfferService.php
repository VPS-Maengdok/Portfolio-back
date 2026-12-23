<?php

namespace App\Service;

use App\DTO\I18n\ServiceOfferI18nDTO;
use App\DTO\ServiceOfferDTO;
use App\Entity\Locale;
use App\Entity\ServiceOffer;
use App\Entity\ServiceOfferI18n;
use App\Repository\ServiceOfferI18nRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ServiceOfferService
{
    public function __construct(
        private readonly I18nService $i18nService,
        private readonly ServiceOfferI18nRepository $serviceOfferI18nRepository,
        private readonly EntityManagerInterface $em
    ) {}

    public function create(ServiceOfferDTO $dto): ServiceOffer
    {
        $offer = $this->hydrate(new ServiceOffer(), $dto);
        $this->em->persist($offer);

        $this->i18nService->setCollectionOnCreate(
            $offer,
            $dto->i18n,
            fn () => new ServiceOfferI18n(),
            fn (ServiceOfferI18n $i18n, ServiceOfferI18nDTO $i18nDTO, Locale $locale) => $this->hydrateI18n($i18n, $i18nDTO, $locale)
        );

        $this->flush();

        return $offer;
    }

    public function update(ServiceOffer $offer, ServiceOfferDTO $dto): ServiceOffer
    {
        $this->i18nService->removeCollectionOnUpdate($offer, $dto->i18n);
        $this->hydrate($offer, $dto);
        $this->i18nService->setCollectionOnUpdate(
            $offer,
            $dto->i18n,
            fn () => new ServiceOfferI18n(),
            fn (ServiceOfferI18n $i18n, ServiceOfferI18nDTO $i18nDTO, Locale $locale) => $this->hydrateI18n($i18n, $i18nDTO, $locale),
            'serviceOffer',
            $this->serviceOfferI18nRepository
        );

        $this->flush();

        return $offer;
    }

    public function delete(ServiceOffer $offer): void
    {
        $this->em->remove($offer);
        $this->flush();
    }

    private function flush(): void
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw str_contains($exception->getMessage(), 'uniq_service_offer_i18n_locale')
                ? new ConflictHttpException('i18n.duplicate', $exception)
                : $exception;
        }
    }

    private function hydrate(ServiceOffer $offer, ServiceOfferDTO $dto): ServiceOffer
    {
        return $offer
            ->setPriceFrom($dto->priceFrom)
            ->setPeriod($dto->period)
            ->setIsHighlighted($dto->isHighlighted)
            ->setIsExample($dto->isExample)
            ->setIsActive($dto->isActive)
            ->setPosition($dto->position);
    }

    private function hydrateI18n(ServiceOfferI18n $i18n, ServiceOfferI18nDTO $dto, Locale $locale): ServiceOfferI18n
    {
        return $i18n
            ->setLabel($dto->label)
            ->setItems($dto->items ?? [])
            ->setLocale($locale);
    }
}
