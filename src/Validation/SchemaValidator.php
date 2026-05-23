<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Validation;

/**
 * Validates tool arguments against a JSON Schema definition.
 *
 * Handles required field checking, type validation, and enum constraints.
 */
final class SchemaValidator
{
    /**
     * Validate arguments against a JSON Schema.
     *
     * @param array<string, mixed> $arguments The arguments to validate
     * @param array<string, mixed> $schema    The JSON Schema definition
     *
     * @return string|null Error message or null if valid
     */
    public static function validate(array $arguments, array $schema): ?string
    {
        $required   = $schema['required'] ?? [];
        $properties = $schema['properties'] ?? [];

        // Check required fields
        foreach ($required as $field) {
            if (!array_key_exists($field, $arguments)) {
                return "missing required field: {$field}";
            }
        }

        // Check that only declared properties are passed (if schema defines properties)
        if ($properties !== []) {
            foreach (array_keys($arguments) as $key) {
                if (!isset($properties[$key])) {
                    return "unexpected field: {$key}";
                }
            }
        }

        // Type checking for each argument
        foreach ($arguments as $key => $value) {
            if (!isset($properties[$key]['type'])) {
                continue;
            }

            $error = self::validateType($key, $value, $properties[$key]);
            if ($error !== null) {
                return $error;
            }
        }

        return null;
    }

    /**
     * Validate a single value against its schema type.
     *
     * @param array<string, mixed> $propSchema
     */
    private static function validateType(string $key, mixed $value, array $propSchema): ?string
    {
        $expected = $propSchema['type'];
        $actual   = self::getJsonType($value);

        // Allow integer where number is expected
        if ($expected === 'number' && $actual === 'integer') {
            return null;
        }

        if ($actual !== $expected) {
            return "field '{$key}' expected {$expected}, got {$actual}";
        }

        // Enum validation
        if (isset($propSchema['enum']) && is_array($propSchema['enum'])) {
            if (!in_array($value, $propSchema['enum'], true)) {
                $allowed = implode(', ', array_map(fn($v) => json_encode($v), $propSchema['enum']));
                return "field '{$key}' must be one of: {$allowed}";
            }
        }

        // String length constraints
        if ($expected === 'string' && is_string($value)) {
            if (isset($propSchema['minLength']) && strlen($value) < $propSchema['minLength']) {
                return "field '{$key}' must be at least {$propSchema['minLength']} characters";
            }
            if (isset($propSchema['maxLength']) && strlen($value) > $propSchema['maxLength']) {
                return "field '{$key}' must be at most {$propSchema['maxLength']} characters";
            }
        }

        // Numeric range constraints
        if (in_array($expected, ['integer', 'number'], true) && is_numeric($value)) {
            if (isset($propSchema['minimum']) && $value < $propSchema['minimum']) {
                return "field '{$key}' must be >= {$propSchema['minimum']}";
            }
            if (isset($propSchema['maximum']) && $value > $propSchema['maximum']) {
                return "field '{$key}' must be <= {$propSchema['maximum']}";
            }
        }

        return null;
    }

    /**
     * Map a PHP value to its JSON Schema type name.
     */
    private static function getJsonType(mixed $value): string
    {
        return match (true) {
            is_string($value) => 'string',
            is_int($value)    => 'integer',
            is_float($value)  => 'number',
            is_bool($value)   => 'boolean',
            is_array($value)  => 'array',
            is_null($value)   => 'null',
            default           => 'unknown',
        };
    }
}
