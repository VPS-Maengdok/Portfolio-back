<?php

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CreationStatusTest extends TestCase
{
    public static function creationRoutes(): iterable
    {
        foreach (glob(__DIR__ . '/../../src/Controller/*Controller.php') as $file) {
            $source = file_get_contents($file);
            $parts = preg_split('/(?=#\[Route\()/', $source);

            foreach ($parts as $part) {
                if (str_contains($part, "name: '_create'") || str_contains($part, "name:'_create'")) {
                    yield basename($file) => [basename($file), $part];
                }
            }
        }
    }

    #[DataProvider('creationRoutes')]
    public function testEveryCreationRouteAnswersCreated(string $file, string $routeSource): void
    {
        self::assertMatchesRegularExpression('/getApiResponse\(\s*201\b/', $routeSource, $file);
        self::assertDoesNotMatchRegularExpression('/getApiResponse\(\s*200\b/', $routeSource, $file);
    }

    public function testEveryResourceControllerHasACreationRoute(): void
    {
        self::assertGreaterThanOrEqual(19, iterator_count(self::creationRoutes()));
    }
}
