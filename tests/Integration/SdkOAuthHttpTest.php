<?php

declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Integration;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Mcp\Server\Authorization\AccessToken;
use Mcp\Server\Session\FileSessionLock;
use Mcp\Server\Session\FileSessionStore;
use Mcp\Server\Transport\Http\OAuth\JwtTokenValidator;
use Mcp\Server\Transport\Http\OAuth\ProtectedResourceMetadata;
use MonkeysLegion\Mcp\Attributes\McpTool;
use MonkeysLegion\Mcp\Discovery\AttributeScanner;
use MonkeysLegion\Mcp\Middleware\SdkHttpMiddleware;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Security\SdkOAuthResource;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Transport\SdkHttpSessions;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

final class SdkOAuthHttpTest extends TestCase
{
    private const ISSUER = 'https://issuer.example.test';
    private const RESOURCE = 'https://mcp.example.test/mcp';
    private string $key;
    private string $directory;

    protected function setUp(): void
    {
        $this->key = random_bytes(64);
        $this->directory = sys_get_temp_dir() . '/ml-mcp-' . bin2hex(random_bytes(12));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $path) {
            unlink($path);
        }
        rmdir($this->directory);
    }

    public function testDiscoveryTokensScopesAndAudit(): void
    {
        $audit = $this->createMock(LoggerInterface::class);
        $audit->expects(self::once())->method('info')->with('mcp.tool.executed', self::callback(static fn (array $event): bool =>
            $event['tool'] === 'fixture' && $event['status'] === 'success'
            && strlen($event['principal_hash']) === 64 && strlen($event['arguments_hash']) === 64));
        $middleware = $this->middleware($audit);
        $dispatch = $this->createMock(RequestHandlerInterface::class);
        $dispatch->expects(self::never())->method('handle');
        $metadata = $middleware->process(new ServerRequest('GET', 'https://mcp.example.test/.well-known/oauth-protected-resource/mcp'), $dispatch);
        self::assertSame(200, $metadata->getStatusCode());
        self::assertSame(self::RESOURCE, $this->body($metadata)['resource']);
        self::assertSame([self::ISSUER], $this->body($metadata)['authorization_servers']);
        $call = ['name' => 'fixture'];
        $unauthorized = $this->rpc($middleware, 'tools/call', params: $call);
        self::assertSame(401, $unauthorized->getStatusCode());
        self::assertStringContainsString('/.well-known/oauth-protected-resource/mcp', $unauthorized->getHeaderLine('WWW-Authenticate'));
        foreach ([['aud' => 'https://other.example.test/mcp'], ['iss' => 'https://other.example.test'], ['exp' => time() - 10]] as $claims) {
            self::assertSame(401, $this->rpc($middleware, 'tools/call', $this->token(claims: $claims), $call)->getStatusCode());
        }
        $forged = (new ServerRequest('POST', self::RESOURCE))->withAttribute(AccessToken::class, new AccessToken(['fixture:read']));
        self::assertSame(401, $middleware->process($forged, $dispatch)->getStatusCode());
        $limited = $this->token(scope: 'other:read');
        self::assertSame([], $this->body($this->rpc($middleware, 'tools/list', $limited))['result']['tools']);
        $denied = $this->rpc($middleware, 'tools/call', $limited, $call);
        self::assertSame(403, $denied->getStatusCode());
        self::assertStringContainsString('insufficient_scope', $denied->getHeaderLine('WWW-Authenticate'));
        self::assertStringContainsString('fixture:read', $denied->getHeaderLine('WWW-Authenticate'));
        $allowed = $this->rpc($middleware, 'tools/call', $this->token(), $call);
        self::assertSame(200, $allowed->getStatusCode());
        self::assertSame('fixed label', $this->body($allowed)['result']['content'][0]['text']);
    }

    public function testNumericLookingScopesAreIndependentlyRequired(): void
    {
        $registry = new McpServer(new ServerInfo('scope-fixture', '1.0.0'));
        AttributeScanner::scan($registry, [new #[McpTool(scopes: ['01'])] class {
            #[McpTool(scopes: ['1'])]
            public function fixture(): string
            {
                return 'fixed label';
            }
        }]);
        $middleware = $this->middleware(registry: $registry);
        $call = ['name' => 'fixture'];
        foreach (['01', '1'] as $scope) {
            $token = $this->token(scope: $scope);
            self::assertSame([], $this->body($this->rpc($middleware, 'tools/list', $token))['result']['tools']);
            $denied = $this->rpc($middleware, 'tools/call', $token, $call);
            self::assertSame(403, $denied->getStatusCode());
            self::assertStringContainsString('scope="01 1"', $denied->getHeaderLine('WWW-Authenticate'));
        }
        $allowed = $this->rpc($middleware, 'tools/call', $this->token(scope: '01 1'), $call);
        self::assertSame(200, $allowed->getStatusCode());
        self::assertSame('fixed label', $this->body($allowed)['result']['content'][0]['text']);
    }

    public function testLegacyTransportCannotExposeScopedTool(): void
    {
        $server = new McpServer(new ServerInfo('legacy-fixture', '1.0.0'));
        $server->addTool('private_fixture', 'Fixture', ['type' => 'object'], static function (): never {
            self::fail('Scoped tool must not run without OAuth.');
        }, ['fixture:read']);
        $list = json_decode($server->handleJson('{"jsonrpc":"2.0","id":1,"method":"tools/list"}'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], $list['result']['tools']);
        $call = json_decode($server->handleJson('{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"private_fixture"}}'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(-32602, $call['error']['code']);
    }

    public function testPersistedSessionAndProgressStreamArePrincipalBound(): void
    {
        $alice = $this->token();
        $bob = $this->token('bob');
        $opened = $this->rpc($this->middleware(persistent: true), 'initialize', $alice, [
            'protocolVersion' => '2025-11-25', 'capabilities' => new \stdClass(),
            'clientInfo' => ['name' => 'fixture', 'version' => '1.0.0'],
        ]);
        self::assertSame(200, $opened->getStatusCode(), (string) $opened->getBody());
        $session = $opened->getHeaderLine('Mcp-Session-Id');
        self::assertNotEmpty($session);
        self::assertSame(202, $this->rpc($this->middleware(persistent: true), 'notifications/initialized', $alice, session: $session)->getStatusCode());
        self::assertSame(404, $this->rpc($this->middleware(persistent: true), 'tools/list', $bob, session: $session)->getStatusCode());
        self::assertSame(403, $this->rpc($this->middleware(persistent: true), 'tools/call', $this->token(scope: 'other:read'), ['name' => 'progress'], $session)->getStatusCode());
        $response = $this->rpc($this->middleware(persistent: true), 'tools/call', $alice, [
            'name' => 'progress', '_meta' => ['progressToken' => 'fixture-progress'],
        ], $session);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/event-stream', $response->getHeaderLine('Content-Type'));
        $frames = array_values(array_filter(iterator_to_array($response->getBody()->chunks(), false)));
        $notice = $this->event($frames[0]);
        self::assertSame('notifications/progress', $notice['method']);
        self::assertSame('fixture-progress', $notice['params']['progressToken']);
        self::assertSame('finished fixture', $this->event(end($frames))['result']['content'][0]['text']);
        self::assertSame(404, $this->rpc($this->middleware(persistent: true), '', $bob, session: $session, httpMethod: 'DELETE')->getStatusCode());
        self::assertSame(200, $this->rpc($this->middleware(persistent: true), '', $alice, session: $session, httpMethod: 'DELETE')->getStatusCode());
        self::assertSame(404, $this->rpc($this->middleware(persistent: true), 'tools/list', $alice, session: $session)->getStatusCode());
    }

    private function token(string $subject = 'alice', string $scope = 'fixture:read', array $claims = []): string
    {
        return JWT::encode($claims + ['iss' => self::ISSUER, 'aud' => self::RESOURCE, 'sub' => $subject,
            'client_id' => 'fixture', 'exp' => time() + 120, 'scope' => $scope], $this->key, 'HS512', 'fixture');
    }

    private function middleware(?LoggerInterface $audit = null, bool $persistent = false, ?McpServer $registry = null): SdkHttpMiddleware
    {
        $registry ??= $this->defaultRegistry();
        $factory = new Psr17Factory();
        $metadata = new ProtectedResourceMetadata(self::RESOURCE, [self::ISSUER], ['fixture:read']);
        $validator = new JwtTokenValidator(self::ISSUER, self::RESOURCE, ['fixture' => new Key($this->key, 'HS512')], ['HS512']);
        return new SdkHttpMiddleware($registry, $factory, $factory, oauth: new SdkOAuthResource($metadata, $validator),
            sessions: $persistent ? new SdkHttpSessions(new FileSessionStore($this->directory), new FileSessionLock($this->directory)) : null,
            audit: $audit);
    }

    private function defaultRegistry(): McpServer
    {
        $registry = new McpServer(new ServerInfo('oauth-fixture', '1.0.0'));
        AttributeScanner::scan($registry, [new class {
            #[McpTool(scopes: ['fixture:read'])]
            public function fixture(): string { return 'fixed label'; }
        }]);
        $registry->addTool('progress', 'Fixture progress', ['type' => 'object'], static function (array $args, callable $report): string {
            $report(1, 2, 'working');
            return 'finished fixture';
        }, scopes: ['fixture:read'], reportsProgress: true);
        return $registry;
    }

    private function rpc(SdkHttpMiddleware $middleware, string $method, ?string $token = null, array $params = [],
        ?string $session = null, string $httpMethod = 'POST'): ResponseInterface
    {
        $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream', 'Mcp-Protocol-Version' => '2025-11-25'];
        if ($token !== null) { $headers['Authorization'] = 'Bearer ' . $token; }
        if ($session !== null) { $headers['Mcp-Session-Id'] = $session; }
        $frame = ['jsonrpc' => '2.0', 'method' => $method, 'params' => (object) $params];
        if ($method !== 'notifications/initialized') { $frame['id'] = 1; }
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');
        return $middleware->process(new ServerRequest($httpMethod, self::RESOURCE, $headers,
            $httpMethod === 'POST' ? json_encode($frame, JSON_THROW_ON_ERROR) : null), $handler);
    }

    private function event(string $frame): array
    {
        self::assertSame(1, preg_match('/^data: (.+)$/m', $frame, $matches));
        return json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    }

    private function body(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }
}
