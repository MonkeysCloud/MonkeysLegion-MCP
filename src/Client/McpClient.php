<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Client;

use MonkeysLegion\Mcp\Exceptions\TransportException;

/**
 * MCP Client — connects to external MCP servers via Streamable HTTP transport.
 *
 * Handles initialize, tools, resources, prompts, and ping operations.
 * Uses ext-curl for HTTP communication with session tracking.
 */
final class McpClient
{
    /** @var array<string, array<string, mixed>> Discovered tools cache */
    private array $tools = [];

    /** @var ?string Server-provided session ID */
    private ?string $sessionId = null;

    /** @var string Negotiated protocol version */
    private string $protocolVersion;

    public function __construct(
        private readonly ClientConfig $config,
    ) {
        $this->protocolVersion = $this->config->requestedVersion;
    }

    // ── Lifecycle ────────────────────────────────────────────

    /**
     * Initialize the MCP session with the server.
     *
     * @return array<string, mixed>
     */
    public function initialize(): array
    {
        $result = $this->send('initialize', [
            'protocolVersion' => $this->config->requestedVersion,
            'capabilities'    => new \stdClass(),
            'clientInfo'      => [
                'name'    => 'MonkeysLegion-MCP-Client',
                'version' => '1.0.0',
            ],
        ]);

        if (isset($result['protocolVersion'])) {
            $this->protocolVersion = $result['protocolVersion'];
        }

        // Send 'initialized' notification (no id = notification)
        $this->notify('notifications/initialized');

        return $result;
    }

    /**
     * Ping the server to check connectivity.
     *
     * @return array<string, mixed>
     */
    public function ping(): array
    {
        return $this->send('ping');
    }

    // ── Tools ────────────────────────────────────────────────

    /**
     * List available tools from the server.
     *
     * @return list<array<string, mixed>>
     */
    public function listTools(): array
    {
        $result = $this->send('tools/list');
        $this->tools = [];

        foreach ($result['tools'] ?? [] as $tool) {
            $this->tools[$tool['name']] = $tool;
        }

        return $result['tools'] ?? [];
    }

    /**
     * Call a tool on the MCP server.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function callTool(string $name, array $arguments = []): array
    {
        return $this->send('tools/call', [
            'name'      => $name,
            'arguments' => (object) $arguments,
        ]);
    }

    // ── Resources ────────────────────────────────────────────

    /**
     * List available resources.
     *
     * @return list<array<string, mixed>>
     */
    public function listResources(): array
    {
        $result = $this->send('resources/list');
        return $result['resources'] ?? [];
    }

    /**
     * Read a resource by URI.
     *
     * @return array<string, mixed>
     */
    public function readResource(string $uri): array
    {
        return $this->send('resources/read', ['uri' => $uri]);
    }

    // ── Prompts ──────────────────────────────────────────────

    /**
     * List available prompts.
     *
     * @return list<array<string, mixed>>
     */
    public function listPrompts(): array
    {
        $result = $this->send('prompts/list');
        return $result['prompts'] ?? [];
    }

    /**
     * Get a prompt with resolved arguments.
     *
     * @param array<string, string> $arguments
     * @return array<string, mixed>
     */
    public function getPrompt(string $name, array $arguments = []): array
    {
        return $this->send('prompts/get', [
            'name'      => $name,
            'arguments' => (object) $arguments,
        ]);
    }

    // ── Accessors ────────────────────────────────────────────

    public function protocolVersion(): string
    {
        return $this->protocolVersion;
    }

    public function sessionId(): ?string
    {
        return $this->sessionId;
    }

    // ── Transport ────────────────────────────────────────────

    /**
     * Send a JSON-RPC request to the MCP server.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function send(string $method, array $params = []): array
    {
        $payload = [
            'jsonrpc' => '2.0',
            'id'      => bin2hex(random_bytes(8)),
            'method'  => $method,
            'params'  => $params !== [] ? (object) $params : new \stdClass(),
        ];

        return $this->doRequest($payload);
    }

    /**
     * Send a JSON-RPC notification (no response expected).
     */
    private function notify(string $method, array $params = []): void
    {
        $payload = [
            'jsonrpc' => '2.0',
            'method'  => $method,
            'params'  => $params !== [] ? (object) $params : new \stdClass(),
        ];

        try {
            $this->doRequest($payload);
        } catch (\Throwable) {
            // Notifications don't require a response — ignore errors
        }
    }

    /**
     * Execute the HTTP request.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function doRequest(array $payload): array
    {
        if (!extension_loaded('curl')) {
            throw new TransportException('ext-curl is required for the MCP HTTP client');
        }

        $headers = array_merge([
            'Content-Type'         => 'application/json',
            'Accept'               => 'application/json',
            'MCP-Protocol-Version' => $this->protocolVersion,
        ], $this->config->headers);

        if ($this->sessionId !== null) {
            $headers['MCP-Session-Id'] = $this->sessionId;
        }

        $ch = curl_init($this->config->serverUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_THROW_ON_ERROR),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->config->timeout,
            CURLOPT_CONNECTTIMEOUT => $this->config->connectTimeout,
            CURLOPT_HTTPHEADER     => array_map(
                fn(string $k, string $v): string => "{$k}: {$v}",
                array_keys($headers),
                array_values($headers),
            ),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => function (mixed $ch, string $header): int {
                if (stripos($header, 'MCP-Session-Id:') === 0) {
                    $this->sessionId = trim(substr($header, 15));
                }
                return strlen($header);
            },
        ]);

        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code >= 400) {
            throw new TransportException("MCP request failed: {$err} (HTTP {$code})");
        }

        $response = json_decode((string) $body, true, 512, JSON_THROW_ON_ERROR);

        if (isset($response['error'])) {
            $errMsg   = $response['error']['message'] ?? 'Unknown MCP error';
            $errCode  = $response['error']['code'] ?? -32603;
            throw new TransportException("MCP error [{$errCode}]: {$errMsg}");
        }

        return $response['result'] ?? [];
    }
}
