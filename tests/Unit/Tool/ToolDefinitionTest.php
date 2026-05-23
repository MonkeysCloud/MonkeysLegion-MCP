<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Tool;

use MonkeysLegion\Mcp\Tool\ToolDefinition;
use MonkeysLegion\Mcp\Tool\ToolResult;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ToolDefinition::class)]
#[CoversClass(ToolResult::class)]
final class ToolDefinitionTest extends TestCase
{
    public function testConstructAndProperties(): void
    {
        $tool = new ToolDefinition(
            name: 'add',
            description: 'Add two numbers',
            inputSchema: ['type' => 'object', 'properties' => ['a' => ['type' => 'integer']]],
            handler: fn($args) => $args['a'] + $args['b'],
        );

        $this->assertSame('add', $tool->name);
        $this->assertSame('Add two numbers', $tool->description);
        $this->assertSame('object', $tool->inputSchema['type']);
    }

    public function testExecuteReturnsToolResult(): void
    {
        $tool = new ToolDefinition('add', 'Add', [], fn($args) => $args['a'] + $args['b']);
        $result = $tool->execute(['a' => 3, 'b' => 5]);

        $this->assertInstanceOf(ToolResult::class, $result);
        $this->assertFalse($result->isError);
        $this->assertSame('8', $result->content[0]['text']);
    }

    public function testExecuteWithStringReturn(): void
    {
        $tool = new ToolDefinition('greet', 'Greet', [], fn($args) => "Hello {$args['name']}!");
        $result = $tool->execute(['name' => 'World']);

        $this->assertSame('Hello World!', $result->content[0]['text']);
    }

    public function testExecuteWithArrayReturn(): void
    {
        $tool = new ToolDefinition('data', 'Data', [], fn($args) => ['sum' => 42]);
        $result = $tool->execute([]);

        $this->assertSame('{"sum":42}', $result->content[0]['text']);
    }

    public function testExecuteWithToolResultReturn(): void
    {
        $tool = new ToolDefinition('custom', 'Custom', [], fn($args) => ToolResult::text('custom result'));
        $result = $tool->execute([]);

        $this->assertSame('custom result', $result->content[0]['text']);
    }

    public function testExecuteCatchesExceptions(): void
    {
        $tool = new ToolDefinition('fail', 'Fail', [], fn($args) => throw new \RuntimeException('Boom'));
        $result = $tool->execute([]);

        $this->assertTrue($result->isError);
        $this->assertSame('Boom', $result->content[0]['text']);
    }

    public function testToArray(): void
    {
        $schema = ['type' => 'object', 'properties' => [], 'required' => []];
        $tool   = new ToolDefinition('test', 'Test tool', $schema, fn() => 'ok');
        $array  = $tool->toArray();

        $this->assertSame('test', $array['name']);
        $this->assertSame('Test tool', $array['description']);
        $this->assertSame($schema, $array['inputSchema']);
    }
}
