<?php

namespace App\Tests\Support;

final class MiniJsonSchema
{
    public function __construct(private readonly array $document) {}

    public static function decode(mixed $value): mixed
    {
        return json_decode(json_encode($value, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
    }

    public function errors(mixed $data, array $schema, string $path = '$'): array
    {
        $schema = $this->resolve($schema);
        $errors = [];

        if (isset($schema['allOf'])) {
            foreach ($schema['allOf'] as $member) {
                array_push($errors, ...$this->errors($data, $member, $path));
            }
        }

        if (isset($schema['oneOf'])) {
            $matching = 0;
            $reasons = [];

            foreach ($schema['oneOf'] as $index => $member) {
                $memberErrors = $this->errors($data, $member, $path);
                if ($memberErrors === []) {
                    ++$matching;
                } else {
                    $reasons[] = '#' . $index . ': ' . implode('; ', array_slice($memberErrors, 0, 3));
                }
            }

            if ($matching !== 1) {
                $errors[] = sprintf('%s matches %d members of oneOf instead of 1 (%s)', $path, $matching, implode(' | ', $reasons));
            }
        }

        if (array_key_exists('const', $schema) && !$this->same($schema['const'], $data)) {
            $errors[] = sprintf('%s must be %s', $path, json_encode($schema['const']));
        }

        if (isset($schema['enum']) && !in_array($data, $schema['enum'], true)) {
            $errors[] = sprintf('%s is not one of %s', $path, json_encode($schema['enum']));
        }

        if (isset($schema['type']) && !$this->hasType($data, (array) $schema['type'])) {
            $errors[] = sprintf('%s is not of type %s', $path, implode('|', (array) $schema['type']));

            return $errors;
        }

        if (is_string($data)) {
            array_push($errors, ...$this->stringErrors($data, $schema, $path));
        }

        if (is_int($data) || is_float($data)) {
            if (isset($schema['minimum']) && $data < $schema['minimum']) {
                $errors[] = sprintf('%s is below %s', $path, $schema['minimum']);
            }
        }

        if (is_array($data)) {
            array_push($errors, ...$this->arrayErrors($data, $schema, $path));
        }

        if ($data instanceof \stdClass) {
            array_push($errors, ...$this->objectErrors($data, $schema, $path));
        }

        return $errors;
    }

    private function resolve(array $schema): array
    {
        while (isset($schema['$ref'])) {
            $target = $this->document;
            foreach (explode('/', substr($schema['$ref'], 2)) as $segment) {
                if (!is_array($target) || !array_key_exists($segment, $target)) {
                    throw new \LogicException('Unresolved reference ' . $schema['$ref']);
                }
                $target = $target[$segment];
            }

            $siblings = $schema;
            unset($siblings['$ref']);
            $schema = array_merge($target, $siblings);
        }

        return $schema;
    }

    private function same(mixed $expected, mixed $actual): bool
    {
        return $expected === $actual || (is_numeric($expected) && is_numeric($actual) && $expected == $actual && is_int($expected) === is_int($actual));
    }

    private function hasType(mixed $data, array $types): bool
    {
        foreach ($types as $type) {
            $matches = match ($type) {
                'null' => $data === null,
                'boolean' => is_bool($data),
                'integer' => is_int($data),
                'number' => is_int($data) || is_float($data),
                'string' => is_string($data),
                'array' => is_array($data),
                'object' => $data instanceof \stdClass,
                default => throw new \LogicException('Unsupported type ' . $type),
            };

            if ($matches) {
                return true;
            }
        }

        return false;
    }

    private function stringErrors(string $data, array $schema, string $path): array
    {
        $errors = [];

        if (isset($schema['pattern']) && preg_match('~' . str_replace('~', '\~', $schema['pattern']) . '~u', $data) !== 1) {
            $errors[] = sprintf('%s does not match %s', $path, $schema['pattern']);
        }

        if (isset($schema['maxLength']) && mb_strlen($data) > $schema['maxLength']) {
            $errors[] = sprintf('%s is longer than %d', $path, $schema['maxLength']);
        }

        if (isset($schema['minLength']) && mb_strlen($data) < $schema['minLength']) {
            $errors[] = sprintf('%s is shorter than %d', $path, $schema['minLength']);
        }

        if (($schema['format'] ?? null) === 'email' && filter_var($data, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = sprintf('%s is not an email address', $path);
        }

        if (($schema['format'] ?? null) === 'date-time' && \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $data) === false) {
            $errors[] = sprintf('%s is not a date-time', $path);
        }

        return $errors;
    }

    private function arrayErrors(array $data, array $schema, string $path): array
    {
        $errors = [];

        if (isset($schema['maxItems']) && count($data) > $schema['maxItems']) {
            $errors[] = sprintf('%s has more than %d items', $path, $schema['maxItems']);
        }

        if (isset($schema['minItems']) && count($data) < $schema['minItems']) {
            $errors[] = sprintf('%s has fewer than %d items', $path, $schema['minItems']);
        }

        if (!empty($schema['uniqueItems']) && count(array_unique(array_map('serialize', $data))) !== count($data)) {
            $errors[] = sprintf('%s has duplicated items', $path);
        }

        if (isset($schema['items'])) {
            foreach ($data as $index => $item) {
                array_push($errors, ...$this->errors($item, $schema['items'], $path . '[' . $index . ']'));
            }
        }

        return $errors;
    }

    private function objectErrors(\stdClass $data, array $schema, string $path): array
    {
        $errors = [];
        $properties = $schema['properties'] ?? [];

        foreach ($schema['required'] ?? [] as $name) {
            if (!property_exists($data, $name)) {
                $errors[] = sprintf('%s lacks %s', $path, $name);
            }
        }

        foreach (get_object_vars($data) as $name => $value) {
            if (isset($properties[$name])) {
                array_push($errors, ...$this->errors($value, $properties[$name], $path . '.' . $name));
            } elseif (($schema['additionalProperties'] ?? true) === false) {
                $errors[] = sprintf('%s has the unexpected property %s', $path, $name);
            }
        }

        return $errors;
    }
}
