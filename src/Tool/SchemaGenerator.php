<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tool;

use MonkeysLegion\Mcp\Attributes\McpParam;

/**
 * Generates JSON Schema from PHP method signatures via reflection.
 *
 * Maps PHP types to JSON Schema types and reads #[McpParam] attributes
 * for descriptions and constraints.
 */
final class SchemaGenerator
{
    /**
     * Generate a JSON Schema for a method's parameters.
     *
     * @return array<string, mixed>
     */
    public static function fromMethod(\ReflectionMethod $method): array
    {
        $properties = [];
        $required   = [];

        foreach ($method->getParameters() as $param) {
            $name = $param->getName();
            $prop = self::parameterToSchema($param);

            // Read #[McpParam] attribute for description
            $mcpParamAttrs = $param->getAttributes(McpParam::class);
            if ($mcpParamAttrs !== []) {
                $mcpParam = $mcpParamAttrs[0]->newInstance();
                if ($mcpParam->description !== null) {
                    $prop['description'] = $mcpParam->description;
                }
                if (!$mcpParam->required && !$param->isOptional()) {
                    // McpParam overrides: don't add to required
                    $properties[$name] = $prop;
                    continue;
                }
            }

            if (!$param->isOptional()) {
                $required[] = $name;
            }

            $properties[$name] = $prop;
        }

        $schema = [
            'type'       => 'object',
            'properties' => $properties,
        ];

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * Map a PHP parameter to a JSON Schema property definition.
     *
     * @return array<string, mixed>
     */
    private static function parameterToSchema(\ReflectionParameter $param): array
    {
        $type = $param->getType();

        if ($type === null) {
            return ['type' => 'string'];
        }

        if ($type instanceof \ReflectionNamedType) {
            $prop = self::namedTypeToSchema($type);

            // Default value
            if ($param->isOptional() && $param->isDefaultValueAvailable()) {
                $prop['default'] = $param->getDefaultValue();
            }

            return $prop;
        }

        if ($type instanceof \ReflectionUnionType) {
            $types = array_map(
                fn(\ReflectionNamedType $t) => self::namedTypeToSchema($t),
                array_filter(
                    $type->getTypes(),
                    fn(\ReflectionType $t) => $t instanceof \ReflectionNamedType && $t->getName() !== 'null',
                ),
            );

            if (count($types) === 1) {
                return reset($types);
            }

            return ['oneOf' => array_values($types)];
        }

        return ['type' => 'string'];
    }

    /**
     * @return array<string, mixed>
     */
    private static function namedTypeToSchema(\ReflectionNamedType $type): array
    {
        $name = $type->getName();

        $schemaType = match ($name) {
            'int'    => 'integer',
            'float'  => 'number',
            'bool'   => 'boolean',
            'string' => 'string',
            'array'  => 'array',
            default  => 'string',
        };

        $prop = ['type' => $schemaType];

        if ($type->allowsNull()) {
            $prop = ['oneOf' => [$prop, ['type' => 'null']]];
        }

        return $prop;
    }
}
