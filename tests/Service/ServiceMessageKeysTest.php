<?php

namespace App\Tests\Service;

use App\Repository\LocaleRepository;
use App\Service\I18nService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ServiceMessageKeysTest extends TestCase
{
    private function service(?object $locale): I18nService
    {
        $repository = $this->createMock(LocaleRepository::class);
        $repository->method('find')->willReturn($locale);

        return new I18nService($this->createMock(EntityManagerInterface::class), $repository);
    }

    private function dto(?int $locale): object
    {
        return (object) ['locale' => $locale];
    }

    public function testMissingLocaleThrowsAKey(): void
    {
        try {
            $this->service(null)->setCollectionOnCreate(new \stdClass(), [$this->dto(null)], fn () => null, fn () => null);
            self::fail('Expected an exception');
        } catch (BadRequestHttpException $exception) {
            self::assertSame('i18n.locale_required', $exception->getMessage());
        }
    }

    public function testUnknownLocaleThrowsAKey(): void
    {
        try {
            $this->service(null)->setCollectionOnCreate(new \stdClass(), [$this->dto(99)], fn () => null, fn () => null);
            self::fail('Expected an exception');
        } catch (NotFoundHttpException $exception) {
            self::assertSame('i18n.locale_not_found', $exception->getMessage());
        }
    }
}
