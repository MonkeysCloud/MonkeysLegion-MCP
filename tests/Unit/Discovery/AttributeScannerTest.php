<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Discovery;

use MonkeysLegion\Mcp\Attributes\McpTool;
use MonkeysLegion\Mcp\Discovery\AttributeScanner;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Tests\Unit\Discovery\Fixtures\SampleMcpCapabilities;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttributeScanner::class)]
final class AttributeScannerTest extends TestCase
{
    private McpServer $server;

    protected function setUp(): void
    {
        $this->server = new McpServer(new ServerInfo());
    }

    public function testScanDiscoversTool(): void
    {
        AttributeScanner::scan($this->server, [SampleMcpCapabilities::class]);

        $tools = $this->server->tools();
        $this->assertArrayHasKey('calculator_add', $tools);
        $this->assertSame('Add two numbers', $tools['calculator_add']->description);
    }

    public function testInheritedScopesDeduplicateOnlyExactMatches(): void
    {
        AttributeScanner::scan($this->server, [new #[McpTool(scopes: ['01', 'Read'])] class {
            #[McpTool(scopes: ['1', '01', 'read'])]
            public function fixture(): string
            {
                return 'fixture';
            }
        }]);

        self::assertSame(['01', 'Read', '1', 'read'], $this->server->tools()['fixture']->scopes);
    }

    public function testScanDiscoversToolWithoutExplicitName(): void
    {
        AttributeScanner::scan($this->server, [SampleMcpCapabilities::class]);

        $tools = $this->server->tools();
        $this->assertArrayHasKey('multiply', $tools);
    }

    public function testScanToolSchemaHasParameters(): void
    {
        AttributeScanner::scan($this->server, [SampleMcpCapabilities::class]);

        $tool = $this->server->tools()['calculator_add'];
        $this->assertArrayHasKey('properties', $tool->inputSchema);
        $this->assertArrayHasKey('a', $tool->inputSchema['properties']);
        $this->assertArrayHasKey('b', $tool->inputSchema['properties']);
        $this->assertSame('integer', $tool->inputSchema['properties']['a']['type']);
    }

    public function testScanToolSchemaHasMcpParamDescription(): void
    {
        AttributeScanner::scan($this->server, [SampleMcpCapabilities::class]);

        $tool = $this->server->tools()['calculator_add'];
        $this->assertSame('First number', $tool->inputSchema['properties']['a']['description']);
        $this->assertSame('Second number', $tool->inputSchema['properties']['b']['description']);
    }

    public function testScanToolExecutes(): void
    {
        AttributeScanner::scan($this->server, [SampleMcpCapabilities::class]);

        $result = $this->server->tools()['calculator_add']->execute(['a' => 3, 'b' => 7]);
        $this->assertFalse($result->isError);
        $this->assertSame('10', $result->content[0]['text']);
    }

    public function testScanDiscoversResource(): void
    {
        AttributeScanner::scan($this->server, [SampleMcpCapabilities::class]);

        $resources = $this->server->resources();
        $this->assertArrayHasKey('app_version', $resources);
        $this->assertSame('app://version', $resources['app_version']->uri);
        $this->assertSame('text/plain', $resources['app_version']->mimeType);
    }

    public function testScanResourceReturnsContent(): void
    {
        AttributeScanner::scan($this->server, [SampleMcpCapabilities::class]);

        $resource = $this->server->resources()['app_version'];
        $this->assertSame('1.0.0', $resource->read());
    }

    public function testScanDiscoversPrompt(): void
    {
        AttributeScanner::scan($this->server, [SampleMcpCapabilities::class]);

        $prompts = $this->server->prompts();
        $this->assertArrayHasKey('greeting', $prompts);
        $this->assertSame('Generate a greeting', $prompts['greeting']->description);
    }

    public function testScanPromptResolves(): void
    {
        AttributeScanner::scan($this->server, [SampleMcpCapabilities::class]);

        $prompt   = $this->server->prompts()['greeting'];
        $messages = $prompt->resolve(['name' => 'World']);
        $this->assertSame('Say hello to World', $messages[0]['content']['text']);
    }

    public function testScanWithInstance(): void
    {
        $instance = new SampleMcpCapabilities();
        AttributeScanner::scan($this->server, [$instance]);

        $this->assertNotEmpty($this->server->tools());
        $this->assertNotEmpty($this->server->resources());
        $this->assertNotEmpty($this->server->prompts());
    }

    public function testScanCountsAllCapabilities(): void
    {
        AttributeScanner::scan($this->server, [SampleMcpCapabilities::class]);

        $this->assertCount(2, $this->server->tools());
        $this->assertCount(1, $this->server->resources());
        $this->assertCount(1, $this->server->prompts());
    }
}
