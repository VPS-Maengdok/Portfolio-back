<?php

namespace App\Tests\Contract;

use App\Tests\Support\MiniJsonSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class QuoteContractSchemaTest extends TestCase
{
    private const CONTRACT = __DIR__ . '/../../docs/openapi/public.yaml';
    private const ADMIN_CONTRACT = __DIR__ . '/../../docs/openapi/admin.yaml';
    private const HASH = '0f1e2d3c4b5a69788796a5b4c3d2e1f00f1e2d3c4b5a69788796a5b4c3d2e1f0';

    private const EXPECTED_STATUSES = [
        '/quotes/estimate' => ['200', '400', '405', '422', '429', '500'],
        '/quotes/token' => ['200', '405', '500'],
        '/quotes' => ['201', '400', '405', '409', '422', '429', '500'],
    ];

    private array $document;
    private MiniJsonSchema $schema;

    protected function setUp(): void
    {
        $this->document = Yaml::parseFile(self::CONTRACT);
        $this->schema = new MiniJsonSchema($this->document);
    }

    private function base(array $override = []): array
    {
        return array_merge([
            'type' => 'question',
            'name' => 'Example Name',
            'email' => 'example@example.com',
            'message' => 'Example question',
            'locale' => 'fr',
            'consent' => true,
            'consentVersion' => 'example-v1',
            'formToken' => 'example-token',
        ], $override);
    }

    private function detailed(array $override = []): array
    {
        return $this->base(array_merge([
            'type' => 'detailed',
            'selection' => ['type' => 'example-type', 'complexity' => 'example-complexity', 'delay' => 'example-delay'],
            'catalogHash' => self::HASH,
        ], $override));
    }

    private function errorsOf(string $schemaName, array $payload): array
    {
        return $this->schema->errors(MiniJsonSchema::decode($payload), ['$ref' => '#/components/schemas/' . $schemaName]);
    }

    private function resolve(array $node): array
    {
        if (!isset($node['$ref'])) {
            return $node;
        }

        $target = $this->document;
        foreach (explode('/', substr($node['$ref'], 2)) as $segment) {
            $target = $target[$segment];
        }

        return $target;
    }

    public function testValidBodiesMatchExactlyOneOfTheTwoRequestShapes(): void
    {
        self::assertSame([], $this->errorsOf('QuoteRequest', $this->detailed()));
        self::assertSame([], $this->errorsOf('QuoteRequest', $this->base()));
        self::assertSame([], $this->errorsOf('QuoteRequest', $this->base(['selection' => null, 'catalogHash' => null, 'website' => null])));
        self::assertSame([], $this->errorsOf('QuoteRequest', $this->detailed(['selection' => ['type' => 'a', 'features' => ['b', 'c'], 'complexity' => 'd', 'delay' => 'e']])));
    }

    public static function refusedBodies(): iterable
    {
        yield 'question with a selection' => [['selection' => ['type' => 'a', 'complexity' => 'b', 'delay' => 'c']], 'question'];
        yield 'question with a catalog hash' => [['catalogHash' => self::HASH], 'question'];
        yield 'detailed without a selection' => [['selection' => null], 'detailed'];
        yield 'detailed without a catalog hash' => [['catalogHash' => null], 'detailed'];
        yield 'detailed with a malformed catalog hash' => [['catalogHash' => 'XYZ'], 'detailed'];
        yield 'unknown type' => [['type' => 'other'], 'question'];
        yield 'unknown field' => [['price' => 10], 'question'];
        yield 'unknown field in the selection' => [['selection' => ['type' => 'a', 'complexity' => 'b', 'delay' => 'c', 'price' => 1]], 'detailed'];
        yield 'consent false' => [['consent' => false], 'question'];
        yield 'empty name' => [['name' => ''], 'question'];
        yield 'name too long' => [['name' => str_repeat('a', 121)], 'question'];
        yield 'invalid email' => [['email' => 'nope'], 'question'];
        yield 'empty message' => [['message' => ''], 'question'];
        yield 'unknown locale' => [['locale' => 'de'], 'question'];
        yield 'empty consent version' => [['consentVersion' => ''], 'question'];
        yield 'empty form token' => [['formToken' => ''], 'question'];
        yield 'form token too long' => [['formToken' => str_repeat('a', 129)], 'question'];
        yield 'too many features' => [['selection' => ['type' => 'a', 'complexity' => 'b', 'delay' => 'c', 'features' => array_map(fn (int $i) => 'f-' . $i, range(1, 51))]], 'detailed'];
        yield 'duplicated features' => [['selection' => ['type' => 'a', 'complexity' => 'b', 'delay' => 'c', 'features' => ['x', 'x']]], 'detailed'];
        yield 'malformed code' => [['selection' => ['type' => 'Bad Code', 'complexity' => 'b', 'delay' => 'c']], 'detailed'];
    }

    #[DataProvider('refusedBodies')]
    public function testRefusedBodiesMatchNeitherRequestShape(array $override, string $base): void
    {
        $payload = $base === 'detailed' ? $this->detailed($override) : $this->base($override);

        self::assertNotSame([], $this->errorsOf('QuoteRequest', $payload));
    }

    public function testRequiredCommonFieldsAreEachRequired(): void
    {
        foreach (['type', 'name', 'email', 'message', 'locale', 'consent', 'consentVersion', 'formToken'] as $field) {
            $payload = $this->base();
            unset($payload[$field]);

            self::assertNotSame([], $this->errorsOf('QuoteRequest', $payload), $field);
        }
    }

    public function testEstimateRequestSchema(): void
    {
        self::assertSame([], $this->errorsOf('QuoteEstimateRequest', ['type' => 'a', 'complexity' => 'b', 'delay' => 'c']));
        self::assertNotSame([], $this->errorsOf('QuoteEstimateRequest', ['type' => 'a', 'complexity' => 'b']));
        self::assertNotSame([], $this->errorsOf('QuoteEstimateRequest', ['type' => 'a', 'complexity' => 'b', 'delay' => 'c', 'extra' => 1]));
        self::assertNotSame([], $this->errorsOf('QuoteEstimateRequest', ['type' => str_repeat('a', 65), 'complexity' => 'b', 'delay' => 'c']));
    }

    public function testOperationsDeclareExactlyTheStatusesOfTheCode(): void
    {
        foreach (self::EXPECTED_STATUSES as $path => $statuses) {
            $declared = array_map('strval', array_keys($this->document['paths'][$path]['post']['responses']));
            sort($declared);

            self::assertSame($statuses, $declared, $path);
            self::assertArrayNotHasKey('get', $this->document['paths'][$path]);
        }
    }

    public function testOperationIdentifiersAreUniqueAndReferencesResolve(): void
    {
        $identifiers = [];
        foreach ($this->document['paths'] as $operations) {
            foreach ($operations as $operation) {
                $identifiers[] = $operation['operationId'];
            }
        }
        self::assertSame($identifiers, array_values(array_unique($identifiers)));

        $document = json_encode($this->document);
        preg_match_all('/"\$ref":"([^"]+)"/', $document, $matches);
        foreach (array_unique($matches[1]) as $reference) {
            $reference = str_replace('\\/', '/', $reference);
            $target = $this->document;
            foreach (explode('/', substr($reference, 2)) as $segment) {
                self::assertArrayHasKey($segment, $target, $reference);
                $target = $target[$segment];
            }
        }
    }

    public function testDiscriminatorMappingMatchesTheMembersAndTheirConstantType(): void
    {
        $union = $this->document['components']['schemas']['QuoteRequest'];

        self::assertSame('type', $union['discriminator']['propertyName']);
        self::assertSame(['detailed', 'question'], array_keys($union['discriminator']['mapping']));

        $members = array_column($union['oneOf'], '$ref');
        self::assertSame(array_values($union['discriminator']['mapping']), $members);

        foreach ($union['discriminator']['mapping'] as $value => $reference) {
            $member = $this->resolve(['$ref' => $reference]);
            $constants = array_filter(array_map(fn (array $part) => $part['properties']['type']['const'] ?? null, $member['allOf']));

            self::assertSame([$value], array_values($constants), $reference);
        }
    }

    public function testEveryQuoteKeyOfTheTranslationsIsInTheContractAndTheOtherWayRound(): void
    {
        $contract = file_get_contents(self::CONTRACT) . file_get_contents(self::ADMIN_CONTRACT);
        $translated = [];

        foreach (['messages', 'validators'] as $domain) {
            $tree = Yaml::parseFile(__DIR__ . "/../../translations/{$domain}.en.yaml");
            $this->flatten($tree['quote'] ?? [], 'quote', $translated);
        }

        self::assertNotEmpty($translated);
        foreach (array_keys($translated) as $key) {
            self::assertStringContainsString($key, $contract, $key . ' is translated but absent from the contract');
        }

        preg_match_all('/\bquote\.[a-z_]+(?:\.[a-z_]+)*\b/', $contract, $matches);
        foreach (array_unique($matches[0]) as $key) {
            self::assertArrayHasKey($key, $translated, $key . ' is in the contract but has no translation');
        }
    }

    private function flatten(array $node, string $prefix, array &$flat): void
    {
        foreach ($node as $name => $value) {
            is_array($value) ? $this->flatten($value, $prefix . '.' . $name, $flat) : $flat[$prefix . '.' . $name] = $value;
        }
    }

    public function testEveryExampleMatchesItsSchema(): void
    {
        $checked = 0;
        $problems = [];

        $media = function (array $content, string $where) use (&$checked, &$problems): void {
            foreach ($content as $type => $entry) {
                foreach ($entry['examples'] ?? [] as $name => $example) {
                    ++$checked;
                    $errors = $this->schema->errors(MiniJsonSchema::decode($example['value']), $entry['schema']);
                    if ($errors !== []) {
                        $problems[] = sprintf('%s %s example %s: %s', $where, $type, $name, implode('; ', array_slice($errors, 0, 4)));
                    }
                }
            }
        };

        foreach ($this->document['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if (isset($operation['requestBody'])) {
                    $media($this->resolve($operation['requestBody'])['content'], strtoupper($method) . ' ' . $path . ' request');
                }
                foreach ($operation['responses'] as $status => $response) {
                    $media($this->resolve($response)['content'] ?? [], strtoupper($method) . ' ' . $path . ' ' . $status);
                }
            }
        }

        foreach ($this->document['components']['responses'] as $name => $response) {
            $media($response['content'] ?? [], 'response ' . $name);
        }

        foreach ($this->document['components']['schemas'] as $name => $schema) {
            foreach ((array) ($schema['examples'] ?? []) as $index => $example) {
                ++$checked;
                $errors = $this->schema->errors(MiniJsonSchema::decode($example), ['$ref' => '#/components/schemas/' . $name]);
                if ($errors !== []) {
                    $problems[] = sprintf('schema %s example %s: %s', $name, $index, implode('; ', $errors));
                }
            }
        }

        self::assertGreaterThanOrEqual(10, $checked, 'The contract carries too few examples');
        self::assertSame([], $problems, implode("\n", $problems));
    }

    public function testEveryQuoteErrorResponseCarriesAnExample(): void
    {
        foreach (['BadRequest', 'MethodNotAllowed', 'UnprocessableEntity', 'PriceChanged', 'TooManyRequests', 'InternalError'] as $name) {
            self::assertNotEmpty($this->document['components']['responses'][$name]['content']['application/json']['examples'], $name);
        }
    }

    public function testRetryAfterIsRequiredAndAtLeastOne(): void
    {
        $header = $this->document['components']['responses']['TooManyRequests']['headers']['Retry-After'];

        self::assertTrue($header['required']);
        self::assertSame('integer', $header['schema']['type']);
        self::assertSame(1, $header['schema']['minimum']);
    }

    public function testUnprocessableEntityDocumentsBothShapesAndEveryKey(): void
    {
        $union = $this->document['components']['responses']['UnprocessableEntity']['content']['application/json']['schema']['oneOf'];
        self::assertCount(2, $union);

        $violationKeys = $this->document['components']['schemas']['QuoteViolationKey']['enum'];
        $businessKeys = $this->document['components']['schemas']['QuoteBusinessErrorKey']['enum'];

        foreach (['quote.type.invalid', 'quote.name.invalid', 'quote.email.invalid', 'quote.message.invalid', 'quote.locale.invalid', 'quote.consent.required', 'quote.consent_version.invalid', 'quote.form_token.required', 'quote.selection.required', 'quote.selection.not_allowed', 'quote.catalog_hash.invalid', 'quote.catalog_hash.required', 'quote.catalog_hash.not_allowed', 'quote.fields.unknown', 'quote.code.invalid', 'quote.features.too_many', 'quote.features.duplicate'] as $key) {
            self::assertContains($key, $violationKeys);
        }

        self::assertSame(['quote.option_unavailable', 'quote.token_invalid', 'quote.token_too_early', 'quote.token_expired'], $businessKeys);
    }

    public function testSpectralRulesGuardTheDiscriminatedUnion(): void
    {
        $rules = Yaml::parseFile(__DIR__ . '/../../.spectral.yaml')['rules'];

        foreach (['discriminator-requires-one-of', 'one-of-members-are-references', 'quote-request-is-discriminated'] as $name) {
            self::assertSame('error', $rules[$name]['severity'], $name);
            self::assertFalse($rules[$name]['resolved'], $name . ' must read the references before they are resolved');
        }

        self::assertSame('schema', $rules['one-of-members-are-references']['then']['function']);
        self::assertSame(['$ref'], $rules['one-of-members-are-references']['then']['functionOptions']['schema']['required']);

        foreach ($this->document['components']['schemas'] as $name => $schema) {
            if (isset($schema['discriminator'])) {
                self::assertNotEmpty($schema['oneOf'], $name);
                self::assertNotEmpty($schema['discriminator']['mapping'], $name);
                foreach ($schema['oneOf'] as $member) {
                    self::assertArrayHasKey('$ref', $member, $name);
                }
            }
        }
    }

    public function testTheContractDoesNotMentionTheDecoyBehaviourNorUndeclaredStatuses(): void
    {
        $contract = file_get_contents(self::CONTRACT);

        self::assertDoesNotMatchRegularExpression('/decoy|honeypot|looks like a success/i', $contract);
        foreach (self::EXPECTED_STATUSES as $path => $statuses) {
            foreach (['401', '403', '503'] as $absent) {
                self::assertArrayNotHasKey($absent, $this->document['paths'][$path]['post']['responses'], $path);
            }
        }
    }
}
