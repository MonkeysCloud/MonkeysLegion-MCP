<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Middleware;

use MonkeysLegion\Mcp\Middleware\McpMiddleware;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Tests\Unit\Middleware\Fixtures\FakeHandler;
use MonkeysLegion\Mcp\Tests\Unit\Middleware\Fixtures\FakeServerRequest;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(McpMiddleware::class)]
final class McpMiddlewareTest extends TestCase
{
    private McpServer $server;
    private McpMiddleware $middleware;

    protected function setUp(): void
    {
        $this->server = new McpServer(new ServerInfo('Test', '1.0.0'));
        $this->server->addTool('echo', 'Echo', ['type' => 'object', 'properties' => ['msg' => ['type' => 'string']], 'required' => ['msg']], fn($a) => $a['msg']);
        $this->middleware = new McpMiddleware($this->server, '/mcp');
    }

    // ── Routing ──────────────────────────────────────────────

    public function testPassesThroughNonMcpPaths(): void
    {
        $request = new FakeServerRequest('GET', '/api/users');
        $handler = new FakeHandler();

        $response = $this->middleware->process($request, $handler);

        $this->assertTrue($handler->wasCalled);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testInterceptsMcpEndpoint(): void
    {
        $request = new FakeServerRequest('POST', '/mcp', json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping',
        ]));
        $handler = new FakeHandler();

        $response = $this->middleware->process($request, $handler);

        $this->assertFalse($handler->wasCalled);
        $this->assertSame(200, $response->getStatusCode());
    }

    // ── POST ─────────────────────────────────────────────────

    public function testPostPing(): void
    {
        $request = new FakeServerRequest('POST', '/mcp', json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping',
        ]));

        $response = $this->middleware->process($request, new FakeHandler());
        $body     = json_decode((string) $response->getBody(), true);

        $this->assertSame(1, $body['id']);
        $this->assertSame([], $body['result']);
    }

    public function testPostToolsCall(): void
    {
        $request = new FakeServerRequest('POST', '/mcp', json_encode([
            'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
            'params' => ['name' => 'echo', 'arguments' => ['msg' => 'hello']],
        ]));

        $response = $this->middleware->process($request, new FakeHandler());
        $body     = json_decode((string) $response->getBody(), true);

        $this->assertSame('hello', $body['result']['content'][0]['text']);
    }

    public function testPostEmptyBody(): void
    {
        $request  = new FakeServerRequest('POST', '/mcp', '');
        $response = $this->middleware->process($request, new FakeHandler());

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testPostMalformedJson(): void
    {
        $request  = new FakeServerRequest('POST', '/mcp', '{invalid}');
        $response = $this->middleware->process($request, new FakeHandler());
        $body     = json_decode((string) $response->getBody(), true);

        $this->assertSame(-32700, $body['error']['code']);
    }

    public function testPostForwardsMcpHeaders(): void
    {
        $request = new FakeServerRequest('POST', '/mcp', json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2024-11-05',
                'capabilities' => [], 'clientInfo' => ['name' => 'T', 'version' => '1.0'],
            ],
        ]), ['MCP-Protocol-Version' => '2024-11-05']);

        $response = $this->middleware->process($request, new FakeHandler());
        $body     = json_decode((string) $response->getBody(), true);

        $this->assertSame('2024-11-05', $body['result']['protocolVersion']);
    }

    public function testPostResponseContainsSessionHeader(): void
    {
        $request = new FakeServerRequest('POST', '/mcp', json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-03-26',
                'capabilities' => [], 'clientInfo' => ['name' => 'T', 'version' => '1.0'],
            ],
        ]));

        $response = $this->middleware->process($request, new FakeHandler());

        $this->assertTrue($response->hasHeader('MCP-Session-Id'));
        $this->assertTrue($response->hasHeader('MCP-Protocol-Version'));
        $this->assertTrue($response->hasHeader('Content-Type'));
    }

    // ── GET ──────────────────────────────────────────────────

    public function testGetReturnsSseEvent(): void
    {
        $request  = new FakeServerRequest('GET', '/mcp');
        $response = $this->middleware->process($request, new FakeHandler());
        $body     = (string) $response->getBody();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('event: open', $body);
        $this->assertStringContainsString('connected', $body);
    }

    // ── DELETE ───────────────────────────────────────────────

    public function testDeleteReturns204(): void
    {
        $request  = new FakeServerRequest('DELETE', '/mcp');
        $response = $this->middleware->process($request, new FakeHandler());

        $this->assertSame(204, $response->getStatusCode());
    }

    // ── Unsupported Methods ──────────────────────────────────

    public function testPutReturns405(): void
    {
        $request  = new FakeServerRequest('PUT', '/mcp');
        $response = $this->middleware->process($request, new FakeHandler());

        $this->assertSame(405, $response->getStatusCode());
    }

    public function testPatchReturns405(): void
    {
        $request  = new FakeServerRequest('PATCH', '/mcp');
        $response = $this->middleware->process($request, new FakeHandler());

        $this->assertSame(405, $response->getStatusCode());
    }

    // ── Custom Endpoint ──────────────────────────────────────

    public function testCustomEndpoint(): void
    {
        $mw = new McpMiddleware($this->server, '/api/mcp');

        // Should pass through /mcp
        $handler = new FakeHandler();
        $mw->process(new FakeServerRequest('POST', '/mcp'), $handler);
        $this->assertTrue($handler->wasCalled);

        // Should intercept /api/mcp
        $handler2 = new FakeHandler();
        $response = $mw->process(
            new FakeServerRequest('POST', '/api/mcp', json_encode([
                'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping',
            ])),
            $handler2,
        );
        $this->assertFalse($handler2->wasCalled);
        $this->assertSame(200, $response->getStatusCode());
    }
}
