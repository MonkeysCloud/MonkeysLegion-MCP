<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Provider;

use InvalidArgumentException;
use MonkeysLegion\Mcp\Discovery\AttributeScanner;
use MonkeysLegion\Mcp\Middleware\McpMiddleware;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Security\HttpAccessPolicy;
use MonkeysLegion\Mcp\Security\HttpRequestBodyLimit;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Transport\StdioTransport;
use MonkeysLegion\Mcp\Transport\StreamableHttpTransport;
use MonkeysLegion\Mcp\Transport\TransportInterface;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * DI Provider — bootstraps the full MCP stack from configuration.
 *
 * Reads an MLC-style configuration array and wires:
 *   - McpServer with ServerInfo
 *   - AttributeScanner for auto-discovery
 *   - Transport (stdio or streamable-http)
 *   - McpMiddleware (for HTTP integration)
 *
 * Usage in a MonkeysLegion DI container:
 *
 *     $config   = MlcParser::parse('config/mcp.mlc');
 *     $provider = new McpProvider($config['mcp'] ?? []);
 *     $server   = $provider->server();
 *     $mw       = $provider->middleware();
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */
final class McpProvider
{
    private ?McpServer $server = null;
    private ?TransportInterface $transport = null;
    private ?McpMiddleware $middleware = null;
    private ?HttpAccessPolicy $httpAccessPolicy = null;

    /**
     * @param array<string, mixed> $config  MLC config (the 'mcp' section)
     * @param LoggerInterface      $logger  PSR-3 logger (optional)
     */
    public function __construct(
        #[\SensitiveParameter] private readonly array $config = [],
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    // ── Factories ────────────────────────────────────────────

    /**
     * Get or create the McpServer instance.
     */
    public function server(): McpServer
    {
        if ($this->server !== null) {
            return $this->server;
        }

        $serverConfig = $this->config['server'] ?? [];
        $serverInfo   = new ServerInfo(
            name: (string) ($serverConfig['name'] ?? 'MonkeysLegion-MCP'),
            version: (string) ($serverConfig['version'] ?? '1.0.0'),
        );

        $this->server = new McpServer($serverInfo, $this->logger);

        // Auto-discover MCP capabilities from configured directories
        $this->runDiscovery();

        return $this->server;
    }

    /**
     * Get or create the transport.
     */
    public function transport(): TransportInterface
    {
        if ($this->transport !== null) {
            return $this->transport;
        }

        $driver = (string) ($this->config['transport'] ?? 'stdio');

        $this->transport = match ($driver) {
            'streamable-http', 'http' => new StreamableHttpTransport($this->logger, $this->httpAccessPolicy(), $this->httpBodyLimit()),
            default                   => new StdioTransport(logger: $this->logger),
        };

        return $this->transport;
    }

    /**
     * Get or create the PSR-15 middleware (for HTTP framework integration).
     */
    public function middleware(): McpMiddleware
    {
        if ($this->middleware !== null) {
            return $this->middleware;
        }

        $endpoint = (string) ($this->config['endpoint'] ?? '/mcp');

        $this->middleware = new McpMiddleware(
            server: $this->server(),
            endpoint: $endpoint,
            accessPolicy: $this->httpAccessPolicy(),
            bodyLimit: $this->httpBodyLimit(),
        );

        return $this->middleware;
    }

    /**
     * Get the raw config.
     *
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->config;
    }

    // ── Internal ─────────────────────────────────────────────

    private function httpBodyLimit(): HttpRequestBodyLimit
    {
        $limit = $this->config['http']['max_request_bytes'] ?? 1_048_576;
        if (!is_int($limit)) {
            throw new InvalidArgumentException('MCP HTTP max_request_bytes must be an integer.');
        }
        return new HttpRequestBodyLimit($limit);
    }

    private function httpAccessPolicy(): HttpAccessPolicy
    {
        if ($this->httpAccessPolicy !== null) {
            return $this->httpAccessPolicy;
        }

        $http = $this->config['http'] ?? [];
        if (!is_array($http)) {
            throw new InvalidArgumentException('MCP HTTP configuration must be a map.');
        }

        $token = $http['bearer_token'] ?? null;
        $origins = $http['allowed_origins'] ?? [];
        if (($token !== null && !is_string($token)) || !is_array($origins)) {
            throw new InvalidArgumentException('Invalid MCP HTTP access configuration.');
        }

        return $this->httpAccessPolicy = new HttpAccessPolicy($token, $origins);
    }

    /**
     * Run attribute discovery on configured directories.
     */
    private function runDiscovery(): void
    {
        $scanConfig = $this->config['scan'] ?? [];
        $directories = $scanConfig['directories'] ?? [];

        foreach ($directories as $entry) {
            $path      = (string) ($entry['path'] ?? '');
            $namespace = (string) ($entry['namespace'] ?? '');

            if ($path !== '' && $namespace !== '') {
                AttributeScanner::scanDirectory($this->server, $path, $namespace);
            }
        }
    }
}
