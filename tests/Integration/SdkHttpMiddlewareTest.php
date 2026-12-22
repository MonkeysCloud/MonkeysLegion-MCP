<?php

declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Integration;

use MonkeysLegion\Mcp\Middleware\SdkHttpMiddleware;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Resource\ResourceDefinition;
use MonkeysLegion\Mcp\Server\McpServer;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class SdkHttpMiddlewareTest extends TestCase
{
    private const HEADERS = [
        'Authorization' => 'Bearer fixture-only',
        'Content-Type' => 'application/json',
        'Accept' => 'application/json, text/event-stream',
    ];

    #[DataProvider('revisions')]
    public function testSessionlessProtocolRoundTrip(string $revision): void
    {
        $middleware = $this->middleware();
        $client = ['name' => 'http-fixture', 'version' => '1.0.0'];
        $meta = [];
        if ($revision === '2026-07-28') {
            $meta = ['_meta' => [
                'io.modelcontextprotocol/protocolVersion' => $revision,
                'io.modelcontextprotocol/clientInfo' => $client,
                'io.modelcontextprotocol/clientCapabilities' => new \stdClass(),
            ]];
            self::assertContains($revision, $this->rpc($middleware, 'server/discover', $meta, $revision)['supportedVersions']);
        } else {
            self::assertSame($revision, $this->rpc($middleware, 'initialize', [
                'protocolVersion' => $revision, 'capabilities' => new \stdClass(), 'clientInfo' => $client,
            ], $revision)['protocolVersion']);
            $notification = $this->send($middleware, '{"jsonrpc":"2.0","method":"notifications/initialized"}', $revision);
            self::assertSame(202, $notification->getStatusCode());
            self::assertSame('', (string) $notification->getBody());
        }
        $list = $this->rpc($middleware, 'tools/list', $meta, $revision);
        self::assertSame(['label'], array_column($list['tools'], 'name'));
        $result = $this->rpc($middleware, 'tools/call', $meta + ['name' => 'label', 'arguments' => new \stdClass()], $revision);
        self::assertSame('fixture', $result['content'][0]['text']);
        $binary = $this->rpc($middleware, 'resources/read', $meta + ['uri' => 'fixture://binary'], $revision);
        self::assertEquals(['uri' => 'fixture://binary', 'mimeType' => 'application/octet-stream', 'blob' => 'AP8='], $binary['contents'][0]);
    }

    public static function revisions(): iterable
    {
        yield ['2025-06-18'];
        yield ['2025-11-25'];
        yield ['2026-07-28'];
    }

    public function testAccessBoundsAndRouteIsolation(): void
    {
        $middleware = $this->middleware(64);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method('handle')->willReturn((new Psr17Factory())->createResponse(204));
        self::assertSame(204, $middleware->process(new ServerRequest('GET', 'http://localhost/health'), $handler)->getStatusCode());
        $unauthorized = $middleware->process(new ServerRequest('POST', 'http://localhost/mcp'), $handler);
        self::assertSame(401, $unauthorized->getStatusCode());
        self::assertSame('Bearer', $unauthorized->getHeaderLine('WWW-Authenticate'));
        $request = new ServerRequest('POST', 'http://localhost/mcp', self::HEADERS);
        self::assertSame(403, $middleware->process($request->withHeader('Origin', 'https://unapproved.example'), $handler)->getStatusCode());
        self::assertSame(403, $middleware->process($request->withHeader('Host', 'unapproved.example'), $handler)->getStatusCode());
        self::assertSame(413, $this->send($middleware, str_repeat(' ', 65), '2025-11-25')->getStatusCode());
        foreach (['GET', 'DELETE'] as $method) {
            $response = $middleware->process($request->withMethod($method), $handler);
            self::assertSame(405, $response->getStatusCode());
            self::assertSame('POST', $response->getHeaderLine('Allow'));
        }
    }

    private function middleware(int $limit = 1_048_576): SdkHttpMiddleware
    {
        $registry = new McpServer(new ServerInfo('http-fixture', '1.0.0'));
        $registry->addTool('label', 'Return a fixed label', ['type' => 'object'], static fn (): string => 'fixture');
        $registry->addResourceDefinition(new ResourceDefinition('binary', 'fixture://binary', 'application/octet-stream',
            content: "\x00\xff", binary: true));
        $factory = new Psr17Factory();
        return new SdkHttpMiddleware($registry, $factory, $factory, 'fixture-only', maxBodyBytes: $limit);
    }

    private function rpc(SdkHttpMiddleware $middleware, string $method, array $params, string $revision): array
    {
        $response = $this->send($middleware, json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params,
        ], JSON_THROW_ON_ERROR), $revision);
        $body = (string) $response->getBody();
        self::assertSame(200, $response->getStatusCode(), $body);
        self::assertFalse($response->hasHeader('Mcp-Session-Id'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $frame = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $frame['id']);
        self::assertArrayNotHasKey('error', $frame, $body);
        return $frame['result'];
    }

    private function send(SdkHttpMiddleware $middleware, string $body, string $revision): ResponseInterface
    {
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');
        $frame = json_decode($body, true);
        $headers = self::HEADERS + [
            'Mcp-Protocol-Version' => $revision,
            'Mcp-Method' => $frame['method'] ?? 'ping',
        ];
        $name = $frame['params']['name'] ?? $frame['params']['uri'] ?? null;
        if ($name !== null) {
            $headers['Mcp-Name'] = $name;
        }
        return $middleware->process(new ServerRequest('POST', 'http://localhost/mcp', $headers, $body), $handler);
    }
}
