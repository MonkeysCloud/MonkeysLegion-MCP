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
    private const string STATELESS_VERSION = '2026-07-28';
    private const array CLIENT_INFO = ['name' => 'MonkeysLegion-MCP-Client', 'version' => '1.0.0'];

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
        if ($this->protocolVersion === self::STATELESS_VERSION) {
            $result = $this->send('server/discover');
            $versions = $result['supportedVersions'] ?? null;
            if (!is_array($versions) || !in_array($this->protocolVersion, $versions, true)) {
                throw new TransportException('MCP server does not advertise the requested stateless protocol version');
            }
            return $result;
        }

        $result = $this->send('initialize', [
            'protocolVersion' => $this->config->requestedVersion,
            'capabilities'    => new \stdClass(),
            'clientInfo'      => self::CLIENT_INFO,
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
     * List available tools from the server without resolving schema references.
     * With $preserveSchemaObjects, nested JSON objects are retained as stdClass
     * so schema documents can be encoded again without changing {} to [].
     *
     * @return list<array<string, mixed>>
     */
    public function listTools(bool $preserveSchemaObjects = false): array
    {
        $result = $this->send('tools/list', preserveObjects: $preserveSchemaObjects);
        $tools = $result['tools'] ?? [];
        if ($preserveSchemaObjects) {
            $tools = array_map(static fn (object $tool): array => (array) $tool, $tools);
        }
        $this->tools = [];

        foreach ($tools as $tool) {
            $this->tools[$tool['name']] = $tool;
        }

        return $tools;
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
    private function send(string $method, array $params = [], bool $preserveObjects = false): array
    {
        $handlers = null;
        if ($this->protocolVersion === self::STATELESS_VERSION) {
            $handlers = in_array($method, ['tools/call', 'prompts/get', 'resources/read'], true)
                ? $this->config->inputHandlers : null;
            $params['_meta'] = [
                'io.modelcontextprotocol/protocolVersion' => $this->protocolVersion,
                'io.modelcontextprotocol/clientInfo' => self::CLIENT_INFO,
                'io.modelcontextprotocol/clientCapabilities' => $handlers?->capabilities() ?? new \stdClass(),
            ];
        }
        $original = $params;
        for ($round = 0; ; $round++) {
            $result = $this->doRequest([
                'jsonrpc' => '2.0',
                'id'      => bin2hex(random_bytes(8)),
                'method'  => $method,
                'params'  => (object) $params,
            ], $preserveObjects || $handlers !== null);
            if ($handlers === null) {
                return $result;
            }
            if (($result['resultType'] ?? null) !== 'input_required') {
                // Keep the public associative-array API on completed calls.
                return $preserveObjects ? $result : json_decode(json_encode($result, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
            }
            if ($round >= $handlers->maxRounds) {
                throw new TransportException('MCP input round limit exceeded.');
            }
            $params = $original + $this->answerInputRequests($handlers, $result);
        }
    }

    /** @return array<string, mixed> */
    private function answerInputRequests(InputHandlers $handlers, array $result): array
    {
        $retry = [];
        if (array_key_exists('requestState', $result)) {
            if (!is_string($result['requestState']) || $result['requestState'] === '') {
                throw new TransportException('Invalid MCP input request state.');
            }
            $retry['requestState'] = $result['requestState'];
        }
        $requests = $result['inputRequests'] ?? new \stdClass();
        if (!$requests instanceof \stdClass || count((array) $requests) > 16) {
            throw new TransportException('Invalid MCP input request map.');
        }
        $callbacks = [];
        foreach ($requests as $key => $request) {
            if ($key === '' || !$request instanceof \stdClass || !is_string($request->method ?? null)
                || !(($request->params ?? null) instanceof \stdClass)) {
                throw new TransportException('Invalid MCP input request.');
            }
            $callback = $handlers->callback($request->method, $request->params);
            if ($callback === null) {
                throw new TransportException('MCP server requested an input capability the client did not enable.');
            }
            $callbacks[] = [$key, $callback, $request->params];
        }
        $responses = new \stdClass();
        foreach ($callbacks as [$key, $callback, $params]) {
            $answer = $callback($params);
            if (!$answer instanceof \stdClass && (!is_array($answer) || ($answer !== [] && array_is_list($answer)))) {
                throw new TransportException('MCP input callback must return a JSON object.');
            }
            $responses->{$key} = (object) $answer;
        }
        if ($callbacks !== []) {
            $retry['inputResponses'] = $responses;
        }
        if ($retry === []) {
            throw new TransportException('MCP input request included neither input nor state.');
        }
        return $retry;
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
    private function doRequest(array $payload, bool $preserveObjects = false): array
    {
        if (!extension_loaded('curl')) {
            throw new TransportException('ext-curl is required for the MCP HTTP client');
        }

        $headers = array_merge([
            'Content-Type'         => 'application/json',
            'Accept'               => 'application/json, text/event-stream',
            'MCP-Protocol-Version' => $this->protocolVersion,
        ], $this->config->headers);

        $stateless = $this->protocolVersion === self::STATELESS_VERSION;
        if ($stateless) {
            $headers['Mcp-Method'] = $payload['method'];
            $name = match ($payload['method']) {
                'tools/call', 'prompts/get' => $payload['params']->name,
                'resources/read' => $payload['params']->uri,
                default => null,
            };
            if ($name !== null) {
                if (preg_match('/[\x00-\x1f\x7f]/', $name)) {
                    throw new TransportException('Invalid MCP name header value');
                }
                $headers['Mcp-Name'] = $name;
            }
        } elseif ($this->sessionId !== null) {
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
            CURLOPT_HEADERFUNCTION => function (mixed $ch, string $header) use ($stateless): int {
                if (!$stateless && stripos($header, 'MCP-Session-Id:') === 0) {
                    $this->sessionId = trim(substr($header, 15));
                }
                return strlen($header);
            },
        ]);

        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);

        if ($body === false || $code >= 400) {
            throw new TransportException("MCP request failed: {$err} (HTTP {$code})");
        }

        if (!isset($payload['id'])) {
            return [];
        }
        $response = str_starts_with(strtolower($contentType), 'text/event-stream')
            ? $this->readSseResponse($body, $payload['id'], $preserveObjects)
            : json_decode($body, !$preserveObjects, 512, JSON_THROW_ON_ERROR);
        if ($response instanceof \stdClass) {
            $response = (array) $response;
        }
        if (!is_array($response) || ($response['id'] ?? null) !== $payload['id']) {
            throw new TransportException('MCP response did not match the request ID');
        }

        if (isset($response['error'])) {
            $error = (array) $response['error'];
            $errMsg = $error['message'] ?? 'Unknown MCP error';
            $errCode = $error['code'] ?? -32603;
            throw new TransportException("MCP error [{$errCode}]: {$errMsg}");
        }

        $result = $response['result'] ?? [];
        return $result instanceof \stdClass ? (array) $result : $result;
    }

    /** Read the terminal JSON-RPC reply from a completed POST stream. */
    private function readSseResponse(string $body, string $id, bool $preserveObjects): array
    {
        foreach (explode("\n\n", str_replace(["\r\n", "\r"], "\n", $body)) as $event) {
            $data = [];
            foreach (explode("\n", $event) as $line) {
                if (str_starts_with($line, 'data:')) {
                    $value = substr($line, 5);
                    $data[] = str_starts_with($value, ' ') ? substr($value, 1) : $value;
                }
            }
            if ($data !== []) {
                $message = json_decode(implode("\n", $data), !$preserveObjects);
                if ($message instanceof \stdClass) {
                    $message = (array) $message;
                }
                if (is_array($message) && ($message['id'] ?? null) === $id
                    && (isset($message['result']) || isset($message['error']))) {
                    return $message;
                }
            }
        }
        throw new TransportException('MCP stream ended without a matching response');
    }
}
