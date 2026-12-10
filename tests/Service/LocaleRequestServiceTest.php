<?php

namespace App\Tests\Service;

use App\Constant\Constant;
use App\Entity\Locale;
use App\Repository\LocaleRepository;
use App\Service\Shared\LocaleRequestService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class LocaleRequestServiceTest extends TestCase
{
    private function repository(): LocaleRepository
    {
        $double = new class () extends LocaleRepository {
            public array $calls = [];

            public function __construct() {}

            public function __call(string $method, array $arguments): mixed
            {
                $this->calls[] = [$method, $arguments];

                return new Locale();
            }
        };

        return $double;
    }

    public function testMissingLocaleParameterFallsBackToDefault(): void
    {
        $repository = $this->repository();

        $locale = (new LocaleRequestService($repository))->getLocaleFromRequest(Request::create('/project/'));

        self::assertInstanceOf(Locale::class, $locale);
        self::assertSame([['findOneByShortened', [Constant::DEFAULT_LOCALE]]], $repository->calls);
    }

    public function testKnownLocaleIsCaseInsensitive(): void
    {
        $repository = $this->repository();

        (new LocaleRequestService($repository))->getLocaleFromRequest(Request::create('/project/?locale=FR'));

        self::assertSame([['findOneByShortened', ['fr']]], $repository->calls);
    }
}
