<?php

namespace App\Tests\Controller;

use App\Entity\Locale;
use App\Repository\CurriculumRepository;
use App\Repository\LocaleRepository;
use App\Service\Shared\LocaleRequestService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class MissingResultTest extends TestCase
{
    public static function detailsEndpoints(): iterable
    {
        foreach (['Company', 'Country', 'Curriculum', 'Education', 'Experience', 'Language', 'Link', 'Project', 'School', 'Skill', 'Status', 'Tag', 'WorkType'] as $name) {
            yield $name => [$name];
        }
    }

    private function withId(object $entity, int $id): object
    {
        (new \ReflectionProperty($entity, 'id'))->setValue($entity, $id);

        return $entity;
    }

    private function localeRequestService(): LocaleRequestService
    {
        $locale = $this->withId((new Locale())->setShortened('fr'), 1);
        $locales = $this->createStub(LocaleRepository::class);
        $locales->method('__call')->willReturn($locale);

        return new LocaleRequestService($locales);
    }

    private function controller(string $name): object
    {
        $class = 'App\\Controller\\' . $name . 'Controller';
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $stubs = [];

        foreach ((new \ReflectionClass($class))->getConstructor()->getParameters() as $parameter) {
            $type = $parameter->getType()->getName();
            if (str_ends_with($type, 'Repository')) {
                $stubs[$parameter->getName()] = $this->emptyRepository($type);
            }
        }

        \Closure::bind(function () use ($stubs): void {
            foreach ($stubs as $property => $stub) {
                $this->$property = $stub;
            }
        }, $controller, $class)();

        return $controller;
    }

    private function emptyRepository(string $type): object
    {
        $repository = $this->createStub($type);
        foreach (['findOneWithLocale', 'findFirstCurriculum'] as $method) {
            if (method_exists($type, $method)) {
                $repository->method($method)->willReturn(null);
            }
        }

        return $repository;
    }

    #[DataProvider('detailsEndpoints')]
    public function testDetailsWithoutTranslationIsNotFound(string $name): void
    {
        $controller = $this->controller($name);
        $arguments = [];

        foreach ((new \ReflectionMethod($controller, 'details'))->getParameters() as $parameter) {
            $type = $parameter->getType()->getName();
            $arguments[] = match (true) {
                $type === Request::class => Request::create('/'),
                $type === LocaleRequestService::class => $this->localeRequestService(),
                str_ends_with($type, 'Repository') => $this->emptyRepository($type),
                default => $this->withId(new $type(), 1),
            };
        }

        $this->expectException(NotFoundHttpException::class);
        $controller->details(...$arguments);
    }

    public function testFirstCurriculumWithoutMatchIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->controller('Curriculum')->detailsFirstCurriculum(Request::create('/'), $this->localeRequestService());
    }

    public function testCurriculumPdfWithoutTranslationIsNotFound(): void
    {
        $curriculum = $this->withId(new \App\Entity\Curriculum(), 1);

        $this->expectException(NotFoundHttpException::class);
        $this->controller('Curriculum')->previewPDF(
            $curriculum,
            Request::create('/'),
            $this->localeRequestService(),
            (new \ReflectionClass(\App\Service\Shared\PdfGenerator::class))->newInstanceWithoutConstructor(),
        );
    }
}
