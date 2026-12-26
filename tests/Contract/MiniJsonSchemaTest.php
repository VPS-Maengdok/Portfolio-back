<?php

namespace App\Tests\Contract;

use App\Tests\Support\MiniJsonSchema;
use PHPUnit\Framework\TestCase;

final class MiniJsonSchemaTest extends TestCase
{
    private function errors(array $schema, mixed $data, array $components = []): array
    {
        return (new MiniJsonSchema(['components' => ['schemas' => $components]]))->errors(MiniJsonSchema::decode($data), $schema);
    }

    public function testTypesIncludingTheOpenApiNullableForm(): void
    {
        self::assertSame([], $this->errors(['type' => ['string', 'null']], null));
        self::assertSame([], $this->errors(['type' => ['string', 'null']], 'text'));
        self::assertNotSame([], $this->errors(['type' => ['string', 'null']], 3));
        self::assertNotSame([], $this->errors(['type' => 'integer'], 1.5));
        self::assertSame([], $this->errors(['type' => 'null'], null));
    }

    public function testEmptyListAndEmptyObjectAreDistinguished(): void
    {
        self::assertSame([], $this->errors(['type' => 'array', 'maxItems' => 0], []));
        self::assertNotSame([], $this->errors(['type' => 'object'], []));
        self::assertSame([], $this->errors(['type' => 'object'], new \stdClass()));
    }

    public function testRequiredAdditionalPropertiesAndNestedProperties(): void
    {
        $schema = ['type' => 'object', 'required' => ['a'], 'additionalProperties' => false, 'properties' => ['a' => ['type' => 'string', 'minLength' => 1]]];

        self::assertSame([], $this->errors($schema, ['a' => 'x']));
        self::assertCount(1, $this->errors($schema, []));
        self::assertCount(1, $this->errors($schema, ['a' => 'x', 'b' => 1]));
        self::assertCount(1, $this->errors($schema, ['a' => '']));
    }

    public function testScalarKeywords(): void
    {
        self::assertNotSame([], $this->errors(['enum' => ['fr', 'en']], 'ko'));
        self::assertNotSame([], $this->errors(['const' => true], false));
        self::assertNotSame([], $this->errors(['pattern' => '^[0-9a-f]{4}$'], 'zzzz'));
        self::assertNotSame([], $this->errors(['maxLength' => 2], 'abc'));
        self::assertNotSame([], $this->errors(['minimum' => 1], 0));
        self::assertNotSame([], $this->errors(['type' => 'string', 'format' => 'email'], 'nope'));
        self::assertNotSame([], $this->errors(['uniqueItems' => true], ['a', 'a']));
    }

    public function testOneOfRequiresExactlyOneMatchAndAllOfRequiresEveryMember(): void
    {
        $oneOf = ['oneOf' => [['type' => 'string'], ['type' => 'integer']]];

        self::assertSame([], $this->errors($oneOf, 'x'));
        self::assertNotSame([], $this->errors($oneOf, true));
        self::assertNotSame([], $this->errors(['oneOf' => [['type' => 'string'], ['maxLength' => 5]]], 'x'));
        self::assertNotSame([], $this->errors(['allOf' => [['type' => 'string'], ['maxLength' => 1]]], 'xx'));
    }

    public function testReferencesAreResolvedAndUnknownOnesFail(): void
    {
        $components = ['Code' => ['type' => 'string', 'pattern' => '^a$']];

        self::assertSame([], $this->errors(['$ref' => '#/components/schemas/Code'], 'a', $components));
        self::assertNotSame([], $this->errors(['$ref' => '#/components/schemas/Code'], 'b', $components));

        $this->expectException(\LogicException::class);
        $this->errors(['$ref' => '#/components/schemas/Missing'], 'a', $components);
    }
}
