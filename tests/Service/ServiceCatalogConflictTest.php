<?php

namespace App\Tests\Service;

use App\DTO\ServiceOfferDTO;
use App\DTO\ServiceOptionDTO;
use App\Repository\LocaleRepository;
use App\Repository\ServiceOfferI18nRepository;
use App\Repository\ServiceOptionI18nRepository;
use App\Repository\ServiceOptionRepository;
use App\Service\I18nService;
use App\Service\ServiceOfferService;
use App\Service\ServiceOptionService;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ServiceCatalogConflictTest extends TestCase
{
    private function violation(string $constraint): UniqueConstraintViolationException
    {
        $driver = new class ('duplicate key value violates unique constraint "' . $constraint . '"') extends \Exception implements DriverException {
            public function getSQLState(): ?string
            {
                return '23505';
            }
        };

        return new UniqueConstraintViolationException($driver, null);
    }

    private function entityManager(string $constraint): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('flush')->willThrowException($this->violation($constraint));

        return $em;
    }

    private function optionService(EntityManagerInterface $em): ServiceOptionService
    {
        $options = $this->createMock(ServiceOptionRepository::class);
        $options->method('findOneBy')->willReturn(null);

        return new ServiceOptionService(
            new I18nService($em, $this->createMock(LocaleRepository::class)),
            $options,
            $this->createMock(ServiceOptionI18nRepository::class),
            $em
        );
    }

    private function optionDto(): ServiceOptionDTO
    {
        $dto = new ServiceOptionDTO();
        $dto->kind = 'feature';
        $dto->code = 'example';
        $dto->price = 100;
        $dto->weeks = 1;
        $dto->i18n = [];

        return $dto;
    }

    private function conflictKey(callable $call): string
    {
        try {
            $call();
        } catch (ConflictHttpException $exception) {
            self::assertInstanceOf(UniqueConstraintViolationException::class, $exception->getPrevious());

            return $exception->getMessage();
        }

        self::fail('Expected a conflict');
    }

    public function testARaceOnTheKindAndCodePairIsAConflict(): void
    {
        $service = $this->optionService($this->entityManager('uniq_service_option_kind_code'));

        self::assertSame('service_option.duplicate_code', $this->conflictKey(fn () => $service->create($this->optionDto())));
    }

    public function testAnotherUniqueViolationOfAnOptionIsATranslationConflict(): void
    {
        $service = $this->optionService($this->entityManager('uniq_service_option_i18n_locale'));

        self::assertSame('i18n.duplicate', $this->conflictKey(fn () => $service->create($this->optionDto())));
    }

    public function testAnUnknownUniqueViolationOfAnOptionIsRethrownAsIs(): void
    {
        $service = $this->optionService($this->entityManager('uniq_something_else'));

        $this->expectException(UniqueConstraintViolationException::class);

        $service->create($this->optionDto());
    }

    public function testAnUnknownUniqueViolationOfAnOfferIsRethrownAsIs(): void
    {
        $em = $this->entityManager('uniq_something_else');
        $service = new ServiceOfferService(
            new I18nService($em, $this->createMock(LocaleRepository::class)),
            $this->createMock(ServiceOfferI18nRepository::class),
            $em
        );
        $dto = new ServiceOfferDTO();
        $dto->priceFrom = 100;
        $dto->i18n = [];

        $this->expectException(UniqueConstraintViolationException::class);

        $service->create($dto);
    }

    public function testAUniqueViolationOfAnOfferIsATranslationConflict(): void
    {
        $em = $this->entityManager('uniq_service_offer_i18n_locale');
        $service = new ServiceOfferService(
            new I18nService($em, $this->createMock(LocaleRepository::class)),
            $this->createMock(ServiceOfferI18nRepository::class),
            $em
        );
        $dto = new ServiceOfferDTO();
        $dto->priceFrom = 100;
        $dto->i18n = [];

        self::assertSame('i18n.duplicate', $this->conflictKey(fn () => $service->create($dto)));
    }
}
