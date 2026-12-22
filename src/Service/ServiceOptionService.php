<?php

namespace App\Service;

use App\DTO\I18n\ServiceOptionI18nDTO;
use App\DTO\ServiceOptionDTO;
use App\Entity\Locale;
use App\Entity\ServiceOption;
use App\Entity\ServiceOptionI18n;
use App\Enum\ServiceOptionKind;
use App\Repository\ServiceOptionI18nRepository;
use App\Repository\ServiceOptionRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ServiceOptionService
{
    public function __construct(
        private readonly I18nService $i18nService,
        private readonly ServiceOptionRepository $serviceOptionRepository,
        private readonly ServiceOptionI18nRepository $serviceOptionI18nRepository,
        private readonly EntityManagerInterface $em
    ) {}

    public function create(ServiceOptionDTO $dto): ServiceOption
    {
        $this->assertUniqueCode($dto, null);

        $option = $this->hydrate(new ServiceOption(), $dto);
        $this->em->persist($option);

        $this->i18nService->setCollectionOnCreate(
            $option,
            $dto->i18n,
            fn () => new ServiceOptionI18n(),
            fn (ServiceOptionI18n $i18n, ServiceOptionI18nDTO $i18nDTO, Locale $locale) => $this->hydrateI18n($i18n, $i18nDTO, $locale)
        );

        $this->flush();

        return $option;
    }

    public function update(ServiceOption $option, ServiceOptionDTO $dto): ServiceOption
    {
        $this->assertUniqueCode($dto, $option);

        $this->i18nService->removeCollectionOnUpdate($option, $dto->i18n);
        $this->hydrate($option, $dto);
        $this->i18nService->setCollectionOnUpdate(
            $option,
            $dto->i18n,
            fn () => new ServiceOptionI18n(),
            fn (ServiceOptionI18n $i18n, ServiceOptionI18nDTO $i18nDTO, Locale $locale) => $this->hydrateI18n($i18n, $i18nDTO, $locale),
            'serviceOption',
            $this->serviceOptionI18nRepository
        );

        $this->flush();

        return $option;
    }

    public function delete(ServiceOption $option): void
    {
        $this->em->remove($option);
        $this->flush();
    }

    public static function decimal(int|float|null $value): ?string
    {
        return $value === null ? null : number_format((float) $value, 2, '.', '');
    }

    private function flush(): void
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $exception) {
            $message = $exception->getMessage();

            throw match (true) {
                str_contains($message, 'uniq_service_option_kind_code') => new ConflictHttpException('service_option.duplicate_code', $exception),
                str_contains($message, 'uniq_service_option_i18n_locale') => new ConflictHttpException('i18n.duplicate', $exception),
                default => $exception,
            };
        }
    }

    private function assertUniqueCode(ServiceOptionDTO $dto, ?ServiceOption $current): void
    {
        $existing = $this->serviceOptionRepository->findOneBy([
            'kind' => ServiceOptionKind::from($dto->kind),
            'code' => $dto->code,
        ]);

        if ($existing !== null && $existing !== $current) {
            throw new ConflictHttpException('service_option.duplicate_code');
        }
    }

    private function hydrate(ServiceOption $option, ServiceOptionDTO $dto): ServiceOption
    {
        return $option
            ->setKind(ServiceOptionKind::from($dto->kind))
            ->setCode($dto->code)
            ->setPrice($dto->price)
            ->setWeeks(self::decimal($dto->weeks))
            ->setMultiplier(self::decimal($dto->multiplier))
            ->setWeeksFactor(self::decimal($dto->weeksFactor))
            ->setIsExample($dto->isExample)
            ->setIsActive($dto->isActive)
            ->setPosition($dto->position);
    }

    private function hydrateI18n(ServiceOptionI18n $i18n, ServiceOptionI18nDTO $dto, Locale $locale): ServiceOptionI18n
    {
        return $i18n
            ->setLabel($dto->label)
            ->setDescription($dto->description)
            ->setLocale($locale);
    }
}
