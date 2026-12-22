<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Middleware;

use MonkeysLegion\Mcp\Middleware\McpMiddleware;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Security\HttpAccessPolicy;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Tests\Unit\Middleware\Fixtures\FakeHandler;
use MonkeysLegion\Mcp\Tests\Unit\Middleware\Fixtures\FakeServerRequest;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(McpMiddleware::class)]
final class McpMiddlewareTest extends TestCase
{
    private const TOKEN = 'test-mcp-token';
    private McpServer $server;
    private McpMiddleware $middleware;

    protected function setUp(): void
    {
        $this->server = new McpServer(new ServerInfo('Test', '1.0.0'));
        $this->server->addTool('echo', 'Echo', ['type' => 'object', 'properties' => ['msg' => ['type' => 'string']], 'required' => ['msg']], fn($a) => $a['msg']);
        $this->middleware = new McpMiddleware($this->server, accessPolicy: new HttpAccessPolicy(self::TOKEN));
    }

    // ── Routing ──────────────────────────────────────────────

    public function testPassesThroughNonMcpPaths(): void
    {
        $request = new FakeServerRequest('GET', '/api/users', headers: ['Origin' => 'https://app.example']);
        $handler = new FakeHandler();

        $response = $this->middleware->process($request, $handler);

        $this->assertTrue($handler->wasCalled);
        $this->assertSame(200, $response->getStatusCode());
    }

    #[DataProvider('endpointMethods')]
    public function testDefaultPolicyDeniesEveryEndpointMethod(string $method): void
    {
        $handler = new FakeHandler();
        $response = (new McpMiddleware($this->server))->process($this->authenticatedRequest($method, '/mcp'), $handler);

        $this->assertFalse($handler->wasCalled);
        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('Bearer', $response->getHeaderLine('WWW-Authenticate'));
        $this->assertFalse($response->hasHeader('MCP-Session-Id'));
    }

    public static function endpointMethods(): iterable
    {
        yield ['POST'];
        yield ['GET'];
        yield ['DELETE'];
    }

    public function testConfiguredPolicyRequiresAuthenticationBeforeReadingBody(): void
    {
        $request = $this->createMock(\Psr\Http\Message\ServerRequestInterface::class);
        $request->method('getUri')->willReturn((new FakeServerRequest('POST', '/mcp'))->getUri());
        $request->method('getHeaders')->willReturn(['MCP-Session-Id' => ['test-session']]);
        $request->expects($this->never())->method('getBody');

        $response = $this->middleware->process($request, new FakeHandler());

        $this->assertSame(401, $response->getStatusCode());
    }

    public function testDefaultOriginAllowlistDisallowsRequestsWithAnOrigin(): void
    {
        $request = $this->authenticatedRequest('GET', '/mcp', headers: ['Origin' => 'https://app.example']);

        $this->assertSame(403, $this->middleware->process($request, new FakeHandler())->getStatusCode());
    }

    private function authenticatedRequest(string $method, string $path, string $body = '', array $headers = []): FakeServerRequest
    {
        return new FakeServerRequest($method, $path, $body, $headers + ['Authorization' => 'Bearer ' . self::TOKEN]);
    }

    public function testInterceptsMcpEndpoint(): void
    {
        $request = $this->authenticatedRequest('POST', '/mcp', json_encode([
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
        $request = $this->authenticatedRequest('POST', '/mcp', json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping',
        ]));

        $response = $this->middleware->process($request, new FakeHandler());
        $body     = json_decode((string) $response->getBody(), true);

        $this->assertSame(1, $body['id']);
        $this->assertSame([], $body['result']);
    }

    public function testPostToolsCall(): void
    {
        $request = $this->authenticatedRequest('POST', '/mcp', json_encode([
            'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
            'params' => ['name' => 'echo', 'arguments' => ['msg' => 'hello']],
        ]));

        $response = $this->middleware->process($request, new FakeHandler());
        $body     = json_decode((string) $response->getBody(), true);

        $this->assertSame('hello', $body['result']['content'][0]['text']);
    }

    public function testConfiguredLimitAcceptsExactSizeAndRejectsOneExtraByte(): void
    {
        $ping = '{"jsonrpc":"2.0","id":1,"method":"ping"}';
        $provider = new \MonkeysLegion\Mcp\Provider\McpProvider([
            'http' => ['bearer_token' => self::TOKEN, 'max_request_bytes' => strlen($ping)],
        ]);
        $middleware = $provider->middleware();
        $handler = new FakeHandler();
        self::assertSame(200, $middleware->process($this->authenticatedRequest('POST', '/mcp', $ping), $handler)->getStatusCode());
        $rejected = $middleware->process($this->authenticatedRequest('POST', '/mcp', $ping . ' '), $handler);
        self::assertSame(413, $rejected->getStatusCode());
        self::assertSame('no-store', $rejected->getHeaderLine('Cache-Control'));
        self::assertFalse($handler->wasCalled);
    }

    public function testPostEmptyBody(): void
    {
        $request  = $this->authenticatedRequest('POST', '/mcp', '');
        $response = $this->middleware->process($request, new FakeHandler());

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testPostMalformedJson(): void
    {
        $request  = $this->authenticatedRequest('POST', '/mcp', '{invalid}');
        $response = $this->middleware->process($request, new FakeHandler());
        $body     = json_decode((string) $response->getBody(), true);

        $this->assertSame(-32700, $body['error']['code']);
    }

    public function testPostForwardsMcpHeaders(): void
    {
        $request = $this->authenticatedRequest('POST', '/mcp', json_encode([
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
        $request = $this->authenticatedRequest('POST', '/mcp', json_encode([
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
        $request  = $this->authenticatedRequest('GET', '/mcp');
        $response = $this->middleware->process($request, new FakeHandler());
        $body     = (string) $response->getBody();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('event: open', $body);
        $this->assertStringContainsString('connected', $body);
    }

    // ── DELETE ───────────────────────────────────────────────

    public function testDeleteReturns204(): void
    {
        $request  = $this->authenticatedRequest('DELETE', '/mcp');
        $response = $this->middleware->process($request, new FakeHandler());

        $this->assertSame(204, $response->getStatusCode());
    }

    // ── Unsupported Methods ──────────────────────────────────

    public function testPutReturns405(): void
    {
        $request  = $this->authenticatedRequest('PUT', '/mcp');
        $response = $this->middleware->process($request, new FakeHandler());

        $this->assertSame(405, $response->getStatusCode());
    }

    public function testPatchReturns405(): void
    {
        $request  = $this->authenticatedRequest('PATCH', '/mcp');
        $response = $this->middleware->process($request, new FakeHandler());

        $this->assertSame(405, $response->getStatusCode());
    }

    // ── Custom Endpoint ──────────────────────────────────────

    public function testCustomEndpoint(): void
    {
        $mw = new McpMiddleware($this->server, '/api/mcp', new HttpAccessPolicy(self::TOKEN));

        // Should pass through /mcp
        $handler = new FakeHandler();
        $mw->process(new FakeServerRequest('POST', '/mcp'), $handler);
        $this->assertTrue($handler->wasCalled);

        // Should intercept /api/mcp
        $handler2 = new FakeHandler();
        $response = $mw->process(
            $this->authenticatedRequest('POST', '/api/mcp', json_encode([
                'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping',
            ])),
            $handler2,
        );
        $this->assertFalse($handler2->wasCalled);
        $this->assertSame(200, $response->getStatusCode());
    }
}
