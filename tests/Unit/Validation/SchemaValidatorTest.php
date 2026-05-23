<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Validation;

use MonkeysLegion\Mcp\Validation\SchemaValidator;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaValidator::class)]
final class SchemaValidatorTest extends TestCase
{
    private static function schema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'name'  => ['type' => 'string'],
                'age'   => ['type' => 'integer', 'minimum' => 0, 'maximum' => 150],
                'score' => ['type' => 'number'],
                'active' => ['type' => 'boolean'],
                'role'  => ['type' => 'string', 'enum' => ['admin', 'user', 'guest']],
            ],
            'required' => ['name', 'age'],
        ];
    }

    public function testValidArguments(): void
    {
        $this->assertNull(SchemaValidator::validate(
            ['name' => 'Alice', 'age' => 30],
            self::schema(),
        ));
    }

    public function testValidArgumentsWithAllFields(): void
    {
        $this->assertNull(SchemaValidator::validate(
            ['name' => 'Bob', 'age' => 25, 'score' => 9.5, 'active' => true, 'role' => 'admin'],
            self::schema(),
        ));
    }

    public function testMissingRequiredField(): void
    {
        $error = SchemaValidator::validate(['age' => 25], self::schema());
        $this->assertStringContainsString('missing required field: name', $error);
    }

    public function testMissingMultipleRequiredFields(): void
    {
        $error = SchemaValidator::validate([], self::schema());
        $this->assertStringContainsString('missing required field:', $error);
    }

    public function testUnexpectedField(): void
    {
        $error = SchemaValidator::validate(
            ['name' => 'Alice', 'age' => 30, 'unknown' => true],
            self::schema(),
        );
        $this->assertStringContainsString('unexpected field: unknown', $error);
    }

    public function testTypeMismatchStringExpectedGotInteger(): void
    {
        $error = SchemaValidator::validate(
            ['name' => 123, 'age' => 30],
            self::schema(),
        );
        $this->assertStringContainsString("field 'name' expected string, got integer", $error);
    }

    public function testTypeMismatchIntegerExpectedGotString(): void
    {
        $error = SchemaValidator::validate(
            ['name' => 'Alice', 'age' => 'thirty'],
            self::schema(),
        );
        $this->assertStringContainsString("field 'age' expected integer, got string", $error);
    }

    public function testIntegerAllowedWhereNumberExpected(): void
    {
        $this->assertNull(SchemaValidator::validate(
            ['name' => 'Alice', 'age' => 30, 'score' => 10],
            self::schema(),
        ));
    }

    public function testBooleanTypeMismatch(): void
    {
        $error = SchemaValidator::validate(
            ['name' => 'Alice', 'age' => 30, 'active' => 'yes'],
            self::schema(),
        );
        $this->assertStringContainsString("field 'active' expected boolean, got string", $error);
    }

    public function testEnumValidValue(): void
    {
        $this->assertNull(SchemaValidator::validate(
            ['name' => 'Alice', 'age' => 30, 'role' => 'admin'],
            self::schema(),
        ));
    }

    public function testEnumInvalidValue(): void
    {
        $error = SchemaValidator::validate(
            ['name' => 'Alice', 'age' => 30, 'role' => 'superadmin'],
            self::schema(),
        );
        $this->assertStringContainsString("field 'role' must be one of:", $error);
    }

    public function testMinimumConstraint(): void
    {
        $error = SchemaValidator::validate(
            ['name' => 'Alice', 'age' => -1],
            self::schema(),
        );
        $this->assertStringContainsString("field 'age' must be >= 0", $error);
    }

    public function testMaximumConstraint(): void
    {
        $error = SchemaValidator::validate(
            ['name' => 'Alice', 'age' => 200],
            self::schema(),
        );
        $this->assertStringContainsString("field 'age' must be <= 150", $error);
    }

    public function testStringLengthConstraints(): void
    {
        $schema = [
            'type'       => 'object',
            'properties' => [
                'code' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 10],
            ],
            'required' => ['code'],
        ];

        $this->assertNull(SchemaValidator::validate(['code' => 'ABC'], $schema));
        $this->assertStringContainsString('at least 3', SchemaValidator::validate(['code' => 'AB'], $schema));
        $this->assertStringContainsString('at most 10', SchemaValidator::validate(['code' => 'ABCDEFGHIJK'], $schema));
    }

    public function testEmptySchemaAllowsAnything(): void
    {
        $this->assertNull(SchemaValidator::validate(['any' => 'thing'], []));
    }

    public function testSchemaWithoutPropertiesSkipsUnexpectedCheck(): void
    {
        $schema = ['type' => 'object', 'required' => ['a']];
        $this->assertNull(SchemaValidator::validate(['a' => 1, 'b' => 2], $schema));
    }

    public function testPropertyWithoutTypeIsSkipped(): void
    {
        $schema = [
            'type'       => 'object',
            'properties' => ['x' => ['description' => 'some field']],
        ];
        $this->assertNull(SchemaValidator::validate(['x' => 'anything'], $schema));
    }

    public function testNullValue(): void
    {
        $schema = [
            'type'       => 'object',
            'properties' => ['x' => ['type' => 'string']],
        ];
        $error = SchemaValidator::validate(['x' => null], $schema);
        $this->assertStringContainsString("field 'x' expected string, got null", $error);
    }

    public function testArrayValue(): void
    {
        $schema = [
            'type'       => 'object',
            'properties' => ['items' => ['type' => 'array']],
        ];
        $this->assertNull(SchemaValidator::validate(['items' => [1, 2, 3]], $schema));
    }
}
