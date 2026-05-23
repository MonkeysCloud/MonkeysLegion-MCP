<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Tool;

use MonkeysLegion\Mcp\Attributes\McpParam;
use MonkeysLegion\Mcp\Tool\SchemaGenerator;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaGenerator::class)]
final class SchemaGeneratorTest extends TestCase
{
    public function testGeneratesSchemaFromMethod(): void
    {
        $ref    = new \ReflectionMethod($this, 'sampleMethod');
        $schema = SchemaGenerator::fromMethod($ref);

        $this->assertSame('object', $schema['type']);
        $this->assertArrayHasKey('name', $schema['properties']);
        $this->assertArrayHasKey('age', $schema['properties']);
        $this->assertContains('name', $schema['required']);
        $this->assertContains('age', $schema['required']);
    }

    public function testIntType(): void
    {
        $ref    = new \ReflectionMethod($this, 'sampleMethod');
        $schema = SchemaGenerator::fromMethod($ref);

        $this->assertSame('integer', $schema['properties']['age']['type']);
    }

    public function testStringType(): void
    {
        $ref    = new \ReflectionMethod($this, 'sampleMethod');
        $schema = SchemaGenerator::fromMethod($ref);

        $this->assertSame('string', $schema['properties']['name']['type']);
    }

    public function testBoolType(): void
    {
        $ref    = new \ReflectionMethod($this, 'sampleMethod');
        $schema = SchemaGenerator::fromMethod($ref);

        $this->assertSame('boolean', $schema['properties']['active']['type']);
    }

    public function testFloatType(): void
    {
        $ref    = new \ReflectionMethod($this, 'sampleMethod');
        $schema = SchemaGenerator::fromMethod($ref);

        $this->assertSame('number', $schema['properties']['score']['type']);
    }

    public function testOptionalParamNotRequired(): void
    {
        $ref    = new \ReflectionMethod($this, 'sampleMethod');
        $schema = SchemaGenerator::fromMethod($ref);

        $this->assertNotContains('active', $schema['required']);
    }

    public function testOptionalParamHasDefault(): void
    {
        $ref    = new \ReflectionMethod($this, 'sampleMethod');
        $schema = SchemaGenerator::fromMethod($ref);

        $this->assertTrue($schema['properties']['active']['default']);
    }

    public function testArrayType(): void
    {
        $ref    = new \ReflectionMethod($this, 'methodWithArray');
        $schema = SchemaGenerator::fromMethod($ref);

        $this->assertSame('array', $schema['properties']['items']['type']);
    }

    public function testNoParamsGeneratesEmptyProperties(): void
    {
        $ref    = new \ReflectionMethod($this, 'methodNoParams');
        $schema = SchemaGenerator::fromMethod($ref);

        $this->assertSame('object', $schema['type']);
        $this->assertSame([], $schema['properties']);
        $this->assertArrayNotHasKey('required', $schema);
    }

    public function testMcpParamDescription(): void
    {
        $ref    = new \ReflectionMethod($this, 'methodWithMcpParam');
        $schema = SchemaGenerator::fromMethod($ref);

        $this->assertSame('The query string', $schema['properties']['query']['description']);
    }

    // ── Sample methods for reflection ────────────────────────

    public function sampleMethod(string $name, int $age, float $score, bool $active = true): void {}

    public function methodWithArray(array $items): void {}

    public function methodNoParams(): void {}

    public function methodWithMcpParam(
        #[McpParam(description: 'The query string')]
        string $query,
    ): void {}
}
