<?php

namespace App\Tests\Contract;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

final class QuoteAdminContractTest extends KernelTestCase
{
    private const CONTRACT = __DIR__ . '/../../docs/openapi/admin.yaml';
    private const PUBLIC_PATHS = ['/quotes', '/quotes/estimate', '/quotes/token'];

    private array $document;

    protected function setUp(): void
    {
        $this->document = Yaml::parseFile(self::CONTRACT);
    }

    private function adminRoutes(): array
    {
        self::bootKernel();
        $found = [];

        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $route) {
            if (!str_starts_with($route->getPath(), '/quotes')) {
                continue;
            }
            foreach ($route->getMethods() as $method) {
                if (!in_array($route->getPath(), self::PUBLIC_PATHS, true) || $method !== 'POST') {
                    $found[] = strtolower($method) . ' ' . $route->getPath();
                }
            }
        }
        sort($found);

        return $found;
    }

    public function testEveryAdministrationQuoteRouteIsDocumentedAndTheOtherWayRound(): void
    {
        $documented = [];
        foreach ($this->document['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = $method . ' ' . $path;
            }
        }
        sort($documented);

        self::assertSame($documented, $this->adminRoutes());
    }

    public function testEveryReferenceResolvesAndEveryOperationRequiresAuthentication(): void
    {
        $encoded = json_encode($this->document, JSON_UNESCAPED_SLASHES);
        preg_match_all('/"\$ref":"#\/components\/([a-zA-Z]+)\/([A-Za-z]+)"/', $encoded, $matches, PREG_SET_ORDER);

        self::assertNotEmpty($matches);
        foreach ($matches as [, $section, $name]) {
            self::assertArrayHasKey($name, $this->document['components'][$section], $section . '/' . $name);
        }
        self::assertSame([['bearerAuth' => []]], $this->document['security']);
        foreach ($this->document['paths'] as $operations) {
            foreach ($operations as $operation) {
                self::assertArrayNotHasKey('security', $operation);
                self::assertArrayHasKey('401', $operation['responses']);
                self::assertArrayHasKey('403', $operation['responses']);
            }
        }
    }
}
