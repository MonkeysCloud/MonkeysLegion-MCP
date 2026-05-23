<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Provider;

use MonkeysLegion\Mcp\Middleware\McpMiddleware;
use MonkeysLegion\Mcp\Provider\McpProvider;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Transport\StdioTransport;
use MonkeysLegion\Mcp\Transport\StreamableHttpTransport;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(McpProvider::class)]
final class McpProviderTest extends TestCase
{
    public function testDefaultServerInfo(): void
    {
        $provider = new McpProvider();
        $server   = $provider->server();

        $this->assertInstanceOf(McpServer::class, $server);
        $this->assertSame('MonkeysLegion-MCP', $server->serverInfo()->name);
        $this->assertSame('1.0.0', $server->serverInfo()->version);
    }

    public function testCustomServerInfo(): void
    {
        $provider = new McpProvider([
            'server' => ['name' => 'MyApp', 'version' => '2.0.0'],
        ]);
        $server = $provider->server();

        $this->assertSame('MyApp', $server->serverInfo()->name);
        $this->assertSame('2.0.0', $server->serverInfo()->version);
    }

    public function testServerIsSingleton(): void
    {
        $provider = new McpProvider();
        $this->assertSame($provider->server(), $provider->server());
    }

    public function testDefaultTransportIsStdio(): void
    {
        $provider  = new McpProvider();
        $transport = $provider->transport();

        $this->assertInstanceOf(StdioTransport::class, $transport);
    }

    public function testHttpTransport(): void
    {
        $provider  = new McpProvider(['transport' => 'streamable-http']);
        $transport = $provider->transport();

        $this->assertInstanceOf(StreamableHttpTransport::class, $transport);
    }

    public function testHttpTransportShortAlias(): void
    {
        $provider  = new McpProvider(['transport' => 'http']);
        $transport = $provider->transport();

        $this->assertInstanceOf(StreamableHttpTransport::class, $transport);
    }

    public function testTransportIsSingleton(): void
    {
        $provider = new McpProvider();
        $this->assertSame($provider->transport(), $provider->transport());
    }

    public function testMiddleware(): void
    {
        $provider   = new McpProvider(['endpoint' => '/api/mcp']);
        $middleware = $provider->middleware();

        $this->assertInstanceOf(McpMiddleware::class, $middleware);
    }

    public function testMiddlewareIsSingleton(): void
    {
        $provider = new McpProvider();
        $this->assertSame($provider->middleware(), $provider->middleware());
    }

    public function testConfigAccessor(): void
    {
        $config   = ['server' => ['name' => 'Test'], 'transport' => 'stdio'];
        $provider = new McpProvider($config);

        $this->assertSame($config, $provider->config());
    }

    public function testDiscoveryWithNonexistentDirectory(): void
    {
        $provider = new McpProvider([
            'scan' => [
                'directories' => [
                    ['path' => '/nonexistent/path', 'namespace' => 'App\\Mcp'],
                ],
            ],
        ]);

        // Should not throw — scanDirectory silently skips missing dirs
        $server = $provider->server();
        $this->assertEmpty($server->tools());
    }

    public function testDiscoveryWithEmptyConfig(): void
    {
        $provider = new McpProvider([
            'scan' => ['directories' => []],
        ]);

        $server = $provider->server();
        $this->assertInstanceOf(McpServer::class, $server);
    }

    public function testDiscoverySkipsMissingPathOrNamespace(): void
    {
        $provider = new McpProvider([
            'scan' => [
                'directories' => [
                    ['path' => '', 'namespace' => 'App\\Mcp'],
                    ['path' => '/some/path', 'namespace' => ''],
                ],
            ],
        ]);

        $server = $provider->server();
        $this->assertInstanceOf(McpServer::class, $server);
    }
}
