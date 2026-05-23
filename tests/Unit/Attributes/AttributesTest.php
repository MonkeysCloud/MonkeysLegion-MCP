<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Attributes;

use MonkeysLegion\Mcp\Attributes\McpParam;
use MonkeysLegion\Mcp\Attributes\McpPrompt;
use MonkeysLegion\Mcp\Attributes\McpResource;
use MonkeysLegion\Mcp\Attributes\McpTool;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(McpTool::class)]
#[CoversClass(McpParam::class)]
#[CoversClass(McpResource::class)]
#[CoversClass(McpPrompt::class)]
final class AttributesTest extends TestCase
{
    public function testMcpToolDefaults(): void
    {
        $attr = new McpTool();
        $this->assertNull($attr->name);
        $this->assertNull($attr->description);
    }

    public function testMcpToolWithValues(): void
    {
        $attr = new McpTool(name: 'myTool', description: 'Does things');
        $this->assertSame('myTool', $attr->name);
        $this->assertSame('Does things', $attr->description);
    }

    public function testMcpParamDefaults(): void
    {
        $attr = new McpParam();
        $this->assertNull($attr->description);
        $this->assertTrue($attr->required);
    }

    public function testMcpParamWithValues(): void
    {
        $attr = new McpParam(description: 'A parameter', required: false);
        $this->assertSame('A parameter', $attr->description);
        $this->assertFalse($attr->required);
    }

    public function testMcpResource(): void
    {
        $attr = new McpResource(uri: 'app://data', name: 'myData', mimeType: 'application/json', description: 'Data');
        $this->assertSame('app://data', $attr->uri);
        $this->assertSame('myData', $attr->name);
        $this->assertSame('application/json', $attr->mimeType);
        $this->assertSame('Data', $attr->description);
    }

    public function testMcpResourceDefaults(): void
    {
        $attr = new McpResource(uri: 'app://x');
        $this->assertSame('text/plain', $attr->mimeType);
        $this->assertNull($attr->name);
        $this->assertNull($attr->description);
    }

    public function testMcpPromptDefaults(): void
    {
        $attr = new McpPrompt();
        $this->assertNull($attr->name);
        $this->assertNull($attr->description);
    }

    public function testMcpPromptWithValues(): void
    {
        $attr = new McpPrompt(name: 'review', description: 'Review code');
        $this->assertSame('review', $attr->name);
        $this->assertSame('Review code', $attr->description);
    }

    public function testMcpToolTargetsViaReflection(): void
    {
        $ref   = new \ReflectionClass(McpTool::class);
        $attrs = $ref->getAttributes(\Attribute::class);
        $this->assertNotEmpty($attrs);
    }

    public function testMcpParamTargetsViaReflection(): void
    {
        $ref   = new \ReflectionClass(McpParam::class);
        $attrs = $ref->getAttributes(\Attribute::class);
        $this->assertNotEmpty($attrs);
    }
}
