<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Integration;

use MonkeysLegion\Mcp\Prompt\PromptDefinition;
use MonkeysLegion\Mcp\Protocol\ProtocolVersion;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Resource\ResourceTemplate;
use MonkeysLegion\Mcp\Server\McpServer;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(McpServer::class)]
final class McpServerIntegrationTest extends TestCase
{
    private McpServer $server;

    protected function setUp(): void
    {
        $this->server = new McpServer(new ServerInfo('TestServer', '1.0.0'));

        // Register a tool
        $this->server->addTool(
            name: 'add',
            description: 'Add two numbers',
            inputSchema: [
                'type'       => 'object',
                'properties' => [
                    'a' => ['type' => 'integer'],
                    'b' => ['type' => 'integer'],
                ],
                'required' => ['a', 'b'],
            ],
            handler: fn(array $args): int => $args['a'] + $args['b'],
        );

        $this->server->addTool(
            name: 'greet',
            description: 'Greet someone',
            inputSchema: [
                'type'       => 'object',
                'properties' => ['name' => ['type' => 'string']],
                'required'   => ['name'],
            ],
            handler: fn(array $args): string => "Hello, {$args['name']}!",
        );

        // Register a resource
        $this->server->addResource(
            name: 'readme',
            uri: 'file:///README.md',
            content: '# Test README',
            mimeType: 'text/markdown',
            description: 'The project readme',
        );

        // Register a resource template
        $this->server->addResourceTemplate(
            new ResourceTemplate('db://users/{id}', 'user_record', 'application/json'),
            fn(array $params): string => json_encode(['id' => $params['id'], 'name' => "User {$params['id']}"]),
        );

        // Register a prompt
        $this->server->addPrompt(new PromptDefinition(
            name: 'explain',
            description: 'Explain a concept',
            arguments: ['topic' => ['description' => 'The topic to explain', 'required' => true]],
            messages: [
                ['role' => 'user', 'content' => ['type' => 'text', 'text' => 'Explain {topic} in simple terms.']],
            ],
        ));
    }

    // ── Initialize ───────────────────────────────────────────

    public function testInitialize(): void
    {
        $result = $this->server->handle($this->request(1, 'initialize', [
            'protocolVersion' => '2025-03-26',
            'capabilities'    => [],
            'clientInfo'      => ['name' => 'TestClient', 'version' => '1.0.0'],
        ]));

        $this->assertSame('2.0', $result['jsonrpc']);
        $this->assertSame(1, $result['id']);
        $this->assertSame('2025-03-26', $result['result']['protocolVersion']);
        $this->assertSame('TestServer', $result['result']['serverInfo']['name']);
        $this->assertArrayHasKey('tools', $result['result']['capabilities']);
        $this->assertArrayHasKey('resources', $result['result']['capabilities']);
        $this->assertArrayHasKey('prompts', $result['result']['capabilities']);
    }

    public function testInitializeWithOldProtocol(): void
    {
        $result = $this->server->handle($this->request(1, 'initialize', [
            'protocolVersion' => '2024-11-05',
            'capabilities'    => [],
            'clientInfo'      => ['name' => 'OldClient', 'version' => '0.1.0'],
        ]));

        $this->assertSame('2024-11-05', $result['result']['protocolVersion']);
        $this->assertArrayNotHasKey('prompts', $result['result']['capabilities']);
    }

    public function testInitializeGeneratesSessionId(): void
    {
        $this->server->handle($this->request(1, 'initialize', [
            'protocolVersion' => '2025-03-26',
            'capabilities'    => [],
            'clientInfo'      => ['name' => 'Test', 'version' => '1.0.0'],
        ]));

        $this->assertNotNull($this->server->sessionId());
        $this->assertSame(32, strlen($this->server->sessionId()));
    }

    // ── Ping ─────────────────────────────────────────────────

    public function testPing(): void
    {
        $result = $this->server->handle($this->request(1, 'ping'));
        $this->assertSame([], $result['result']);
    }

    // ── Tools ────────────────────────────────────────────────

    public function testToolsList(): void
    {
        $result = $this->server->handle($this->request(2, 'tools/list'));

        $tools = $result['result']['tools'];
        $this->assertCount(2, $tools);
        $this->assertSame('add', $tools[0]['name']);
        $this->assertSame('greet', $tools[1]['name']);
    }

    public function testLegacyRegistryDoesNotExposeOrExecuteGatewayTools(): void
    {
        $called = false;
        $this->server->addGatewayTool('interactive', 'Needs a gateway', ['type' => 'object'],
            static function () use (&$called): string {
                $called = true;
                return 'unexpected';
            });
        $list = $this->server->handle($this->request(2, 'tools/list'));
        $this->assertNotContains('interactive', array_column($list['result']['tools'], 'name'));
        $call = $this->server->handle($this->request(3, 'tools/call', ['name' => 'interactive']));
        $this->assertSame(-32602, $call['error']['code']);
        $this->assertFalse($called);
    }

    public function testLegacyRegistryDoesNotExposeOrResolveGatewayPrompts(): void
    {
        $this->server->addPrompt(new PromptDefinition('interactive_prompt', 'Needs a gateway',
            gatewayHandler: static fn () => throw new \LogicException('Unexpected gateway invocation.')));
        $list = $this->server->handle($this->request(2, 'prompts/list'));
        $this->assertNotContains('interactive_prompt', array_column($list['result']['prompts'], 'name'));
        $result = $this->server->handle($this->request(3, 'prompts/get', ['name' => 'interactive_prompt']));
        $this->assertSame(-32602, $result['error']['code']);
    }

    public function testToolsCallSuccess(): void
    {
        $result = $this->server->handle($this->request(3, 'tools/call', [
            'name'      => 'add',
            'arguments' => ['a' => 10, 'b' => 20],
        ]));

        $this->assertFalse($result['result']['isError']);
        $this->assertSame('30', $result['result']['content'][0]['text']);
    }

    public function testToolsCallWithStringResult(): void
    {
        $result = $this->server->handle($this->request(4, 'tools/call', [
            'name'      => 'greet',
            'arguments' => ['name' => 'Alice'],
        ]));

        $this->assertFalse($result['result']['isError']);
        $this->assertSame('Hello, Alice!', $result['result']['content'][0]['text']);
    }

    public function testToolsCallUnknownTool(): void
    {
        $result = $this->server->handle($this->request(5, 'tools/call', [
            'name' => 'nonexistent',
        ]));

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('Unknown tool', $result['error']['message']);
    }

    public function testToolsCallMissingName(): void
    {
        $result = $this->server->handle($this->request(6, 'tools/call', []));

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('non-empty string', $result['error']['message']);
    }

    public function testToolsCallInvalidArguments(): void
    {
        $result = $this->server->handle($this->request(7, 'tools/call', [
            'name'      => 'add',
            'arguments' => ['a' => 'not_a_number', 'b' => 5],
        ]));

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('Invalid arguments', $result['error']['message']);
    }

    public function testToolsCallMissingRequiredArgument(): void
    {
        $result = $this->server->handle($this->request(8, 'tools/call', [
            'name'      => 'add',
            'arguments' => ['a' => 5],
        ]));

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('missing required field: b', $result['error']['message']);
    }

    // ── Resources ────────────────────────────────────────────

    public function testResourcesList(): void
    {
        $result = $this->server->handle($this->request(10, 'resources/list'));

        $resources = $result['result']['resources'];
        $this->assertCount(1, $resources);
        $this->assertSame('readme', $resources[0]['name']);
        $this->assertSame('file:///README.md', $resources[0]['uri']);
    }

    public function testResourcesReadStatic(): void
    {
        $result = $this->server->handle($this->request(11, 'resources/read', [
            'uri' => 'file:///README.md',
        ]));

        $this->assertSame('# Test README', $result['result']['contents'][0]['text']);
        $this->assertSame('text/markdown', $result['result']['contents'][0]['mimeType']);
    }

    public function testResourcesReadTemplate(): void
    {
        $result = $this->server->handle($this->request(12, 'resources/read', [
            'uri' => 'db://users/42',
        ]));

        $decoded = json_decode($result['result']['contents'][0]['text'], true);
        $this->assertSame('42', $decoded['id']);
        $this->assertSame('User 42', $decoded['name']);
    }

    public function testResourcesReadNotFound(): void
    {
        $result = $this->server->handle($this->request(13, 'resources/read', [
            'uri' => 'file:///nonexistent',
        ]));

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('Resource not found', $result['error']['message']);
    }

    public function testResourcesReadEmptyUri(): void
    {
        $result = $this->server->handle($this->request(14, 'resources/read', []));

        $this->assertArrayHasKey('error', $result);
    }

    public function testResourcesTemplatesList(): void
    {
        $result = $this->server->handle($this->request(15, 'resources/templates/list'));

        $templates = $result['result']['resourceTemplates'];
        $this->assertCount(1, $templates);
        $this->assertSame('user_record', $templates[0]['name']);
        $this->assertSame('db://users/{id}', $templates[0]['uriTemplate']);
    }

    // ── Prompts ──────────────────────────────────────────────

    public function testPromptsList(): void
    {
        $result = $this->server->handle($this->request(20, 'prompts/list'));

        $prompts = $result['result']['prompts'];
        $this->assertCount(1, $prompts);
        $this->assertSame('explain', $prompts[0]['name']);
    }

    public function testPromptsGet(): void
    {
        $result = $this->server->handle($this->request(21, 'prompts/get', [
            'name'      => 'explain',
            'arguments' => ['topic' => 'PHP 8.4'],
        ]));

        $this->assertSame('Explain a concept', $result['result']['description']);
        $this->assertSame('Explain PHP 8.4 in simple terms.', $result['result']['messages'][0]['content']['text']);
    }

    public function testPromptsGetNotFound(): void
    {
        $result = $this->server->handle($this->request(22, 'prompts/get', [
            'name' => 'nonexistent',
        ]));

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('Prompt not found', $result['error']['message']);
    }

    public function testPromptsGetEmptyName(): void
    {
        $result = $this->server->handle($this->request(23, 'prompts/get', []));

        $this->assertArrayHasKey('error', $result);
    }

    // ── Unknown Method ───────────────────────────────────────

    public function testUnknownMethod(): void
    {
        $result = $this->server->handle($this->request(30, 'unknown/method'));

        $this->assertArrayHasKey('error', $result);
        $this->assertSame(-32601, $result['error']['code']);
        $this->assertStringContainsString('unknown/method', $result['error']['message']);
    }

    // ── JSON Handling ────────────────────────────────────────

    public function testHandleJson(): void
    {
        $json     = json_encode($this->request(40, 'ping'));
        $response = $this->server->handleJson($json);
        $decoded  = json_decode($response, true);

        $this->assertSame(40, $decoded['id']);
        $this->assertSame([], $decoded['result']);
    }

    public function testHandleJsonBatch(): void
    {
        $batch = json_encode([
            $this->request(41, 'ping'),
            $this->request(42, 'tools/list'),
        ]);
        $response = $this->server->handleJson($batch);
        $decoded  = json_decode($response, true);

        $this->assertCount(2, $decoded);
        $this->assertSame(41, $decoded[0]['id']);
        $this->assertSame(42, $decoded[1]['id']);
    }

    public function testHandleJsonMalformed(): void
    {
        $response = $this->server->handleJson('{invalid}');
        $decoded  = json_decode($response, true);

        $this->assertArrayHasKey('error', $decoded);
        $this->assertSame(-32700, $decoded['error']['code']);
    }

    // ── Headers & Session ────────────────────────────────────

    public function testProcessHeaders(): void
    {
        $this->server->handle($this->request(50, 'ping'), [
            'MCP-Protocol-Version' => '2024-11-05',
            'MCP-Session-Id'       => 'test-session-123',
        ]);

        $this->assertSame(ProtocolVersion::V_2024_11_05, $this->server->protocolVersion());
        $this->assertSame('test-session-123', $this->server->sessionId());
    }

    public function testResponseHeaders(): void
    {
        $this->server->generateSessionId();
        $headers = $this->server->responseHeaders();

        $this->assertSame('application/json', $headers['Content-Type']);
        $this->assertSame('2025-03-26', $headers['MCP-Protocol-Version']);
        $this->assertArrayHasKey('MCP-Session-Id', $headers);
    }

    public function testResponseHeadersWithoutSession(): void
    {
        $headers = $this->server->responseHeaders();
        $this->assertArrayNotHasKey('MCP-Session-Id', $headers);
    }

    // ── Accessors ────────────────────────────────────────────

    public function testToolsAccessor(): void
    {
        $this->assertCount(2, $this->server->tools());
        $this->assertArrayHasKey('add', $this->server->tools());
        $this->assertArrayHasKey('greet', $this->server->tools());
    }

    public function testResourcesAccessor(): void
    {
        $this->assertCount(1, $this->server->resources());
    }

    public function testResourceTemplatesAccessor(): void
    {
        $this->assertCount(1, $this->server->resourceTemplates());
    }

    public function testPromptsAccessor(): void
    {
        $this->assertCount(1, $this->server->prompts());
    }

    public function testServerInfo(): void
    {
        $info = $this->server->serverInfo();
        $this->assertSame('TestServer', $info->name);
        $this->assertSame('1.0.0', $info->version);
    }

    // ── Helper ───────────────────────────────────────────────

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function request(int $id, string $method, array $params = []): array
    {
        return [
            'jsonrpc' => '2.0',
            'id'      => $id,
            'method'  => $method,
            'params'  => $params,
        ];
    }
}
