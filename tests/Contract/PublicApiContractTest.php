<?php

namespace App\Tests\Contract;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

final class PublicApiContractTest extends KernelTestCase
{
    private const CONTRACT = __DIR__ . '/../../docs/openapi/public.yaml';

    private const EXEMPT_GET_PREFIXES = [
        '/user' => 'administration area, not part of the public contract',
        '/quotes' => 'administrator only, documented in admin.yaml',
        '/company' => 'administrator only, the employer names of hidden entries are never public',
        '/school' => 'administrator only, the school names of hidden entries are never public',
        '/_' => 'framework internals (profiler, web debug toolbar, error preview)',
    ];

    private const EXPECTED_ERROR_KEYS = [
        '400' => 'error.bad_request',
        '401' => 'error.unauthorized',
        '403' => 'error.forbidden',
        '404' => 'error.not_found',
        '405' => 'error.method_not_allowed',
        '422' => 'error.validation_failed',
        '429' => 'error.too_many_requests',
        '500' => 'error.internal',
    ];

    private const ADMIN_WRITES_EXEMPTION = 'POST, PUT and DELETE routes are administration writes, outside of the public contract';

    private const PUBLIC_WRITES = [
        '/quotes/estimate' => ['post'],
        '/quotes/token' => ['post'],
        '/quotes' => ['post'],
    ];

    private array $document;

    protected function setUp(): void
    {
        $this->document = Yaml::parseFile(self::CONTRACT);
    }

    private function getRoutes(): array
    {
        self::bootKernel();
        $routes = [];

        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            $methods = $route->getMethods();
            if ($methods !== [] && !in_array('GET', $methods, true)) {
                continue;
            }
            if ($this->exemptionOf($route->getPath()) !== null) {
                continue;
            }
            $routes[$route->getPath()] = $name;
        }

        ksort($routes);

        return $routes;
    }

    private function exemptionOf(string $path): ?string
    {
        foreach (self::EXEMPT_GET_PREFIXES as $prefix => $reason) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/') || ($prefix === '/_' && str_starts_with($path, '/_'))) {
                return $reason;
            }
        }

        return null;
    }

    private function resolve(array|string|int|bool|null $node): mixed
    {
        if (!is_array($node) || !isset($node['$ref'])) {
            return $node;
        }

        $target = $this->document;
        foreach (explode('/', substr($node['$ref'], 2)) as $segment) {
            if (!is_array($target) || !array_key_exists($segment, $target)) {
                return null;
            }
            $target = $target[$segment];
        }

        return $target;
    }

    private function collectRefs(mixed $node, array &$refs): void
    {
        if (!is_array($node)) {
            return;
        }
        foreach ($node as $key => $value) {
            if ($key === '$ref' && is_string($value)) {
                $refs[] = $value;
                continue;
            }
            $this->collectRefs($value, $refs);
        }
    }

    private function pathParameters(string $path): array
    {
        preg_match_all('/\{([^}]+)\}/', $path, $matches);

        return $matches[1];
    }

    public function testEveryPublicGetRouteIsDocumented(): void
    {
        $problems = [];

        foreach ($this->getRoutes() as $path => $name) {
            if (!isset($this->document['paths'][$path]['get'])) {
                $problems[] = sprintf('GET %s (route "%s") is missing from public.yaml', $path, $name);
            }
        }

        self::assertSame([], $problems, "Routes absent from the contract:\n" . implode("\n", $problems));
    }

    public function testEveryDocumentedGetPathIsARealRouteWithTheSamePathParameters(): void
    {
        $routes = $this->getRoutes();
        $problems = [];

        foreach ($this->document['paths'] as $path => $operations) {
            if (!isset($operations['get'])) {
                continue;
            }
            if (!isset($routes[$path])) {
                $problems[] = sprintf('GET %s is documented but no such route exists', $path);
                continue;
            }

            $declared = [];
            foreach ($operations['get']['parameters'] ?? [] as $parameter) {
                $parameter = $this->resolve($parameter);
                if (($parameter['in'] ?? null) === 'path') {
                    $declared[] = $parameter['name'];
                }
            }
            $expected = $this->pathParameters($path);
            sort($declared);
            sort($expected);

            if ($declared !== $expected) {
                $problems[] = sprintf('GET %s declares the path parameters [%s] but the path has [%s]', $path, implode(', ', $declared), implode(', ', $expected));
            }
        }

        self::assertSame([], $problems, "Documented paths without a matching route:\n" . implode("\n", $problems));
    }

    public function testEveryPublicWriteIsARealRouteAndIsDocumented(): void
    {
        self::bootKernel();
        $router = static::getContainer()->get(RouterInterface::class);
        $problems = [];

        foreach (self::PUBLIC_WRITES as $path => $methods) {
            foreach ($methods as $method) {
                $exists = false;
                foreach ($router->getRouteCollection() as $route) {
                    if ($route->getPath() === $path && in_array(strtoupper($method), $route->getMethods(), true)) {
                        $exists = true;
                    }
                }
                if (!$exists) {
                    $problems[] = sprintf('%s %s is listed as a public write but no such route exists', strtoupper($method), $path);
                }
                if (!isset($this->document['paths'][$path][$method])) {
                    $problems[] = sprintf('%s %s is listed as a public write but is missing from public.yaml', strtoupper($method), $path);
                }
            }
        }

        self::assertSame([], $problems, implode("\n", $problems));
    }

    public function testTheContractDocumentsNoWriteOperation(): void
    {
        $problems = [];

        foreach ($this->document['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                if ($method !== 'get' && !in_array($method, self::PUBLIC_WRITES[$path] ?? [], true)) {
                    $problems[] = sprintf('%s %s is documented: %s', strtoupper($method), $path, self::ADMIN_WRITES_EXEMPTION);
                }
            }
        }

        self::assertSame([], $problems, implode("\n", $problems));
    }

    public function testEveryReferenceResolves(): void
    {
        $refs = [];
        $this->collectRefs($this->document, $refs);
        $problems = [];

        foreach (array_unique($refs) as $ref) {
            if (!str_starts_with($ref, '#/components/') || $this->resolve(['$ref' => $ref]) === null) {
                $problems[] = $ref;
            }
        }

        self::assertNotEmpty($refs, 'The contract has no reference at all');
        self::assertSame([], $problems, "Unresolved references:\n" . implode("\n", $problems));
    }

    public function testEveryDeclaredResponseHasAValidCodeAndTheExpectedKey(): void
    {
        $problems = [];

        foreach ($this->document['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if (!isset($operation['responses']) || $operation['responses'] === []) {
                    $problems[] = sprintf('%s %s has no response', strtoupper($method), $path);
                    continue;
                }

                foreach ($operation['responses'] as $code => $response) {
                    $code = (string) $code;
                    if (preg_match('/^[1-5][0-9]{2}$/', $code) !== 1) {
                        $problems[] = sprintf('%s %s declares the invalid HTTP code "%s"', strtoupper($method), $path, $code);
                        continue;
                    }

                    $resolved = $this->resolve($response);
                    if (!is_array($resolved) || !isset($resolved['description'])) {
                        $problems[] = sprintf('%s %s %s has no description', strtoupper($method), $path, $code);
                        continue;
                    }

                    preg_match_all('/\berror\.[a-z_]+\b/', json_encode($resolved), $matches);
                    $expected = self::EXPECTED_ERROR_KEYS[$code] ?? null;
                    foreach (array_unique($matches[0]) as $key) {
                        if ($key !== $expected) {
                            $problems[] = sprintf('%s %s %s mentions "%s" but %s', strtoupper($method), $path, $code, $key, $expected === null ? 'a success code has no error key' : 'expects "' . $expected . '"');
                        }
                    }
                    if ($expected !== null && $matches[0] === []) {
                        $problems[] = sprintf('%s %s %s does not mention the key "%s"', strtoupper($method), $path, $code, $expected);
                    }
                }
            }
        }

        self::assertSame([], $problems, "Invalid responses:\n" . implode("\n", $problems));
    }

    public function testEveryExpectedErrorKeyIsTranslated(): void
    {
        $translated = Yaml::parseFile(__DIR__ . '/../../translations/messages.en.yaml');

        foreach (self::EXPECTED_ERROR_KEYS as $code => $key) {
            [$group, $name] = explode('.', $key);
            self::assertArrayHasKey($name, $translated[$group] ?? [], sprintf('The key %s expected for %s is not translated', $key, $code));
        }
    }

    public function testCatalogSchemasDeclareTheActiveFlag(): void
    {
        foreach (['ServiceOfferBase', 'ServiceOptionBase'] as $name) {
            $schema = $this->document['components']['schemas'][$name];

            self::assertContains('isActive', $schema['required'], $name);
            self::assertSame('boolean', $schema['properties']['isActive']['type'], $name);
        }
    }
}
