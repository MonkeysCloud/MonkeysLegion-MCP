<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Transport;

use MonkeysLegion\Mcp\Exceptions\HttpAccessDeniedException;
use MonkeysLegion\Mcp\Security\HttpAccessPolicy;
use MonkeysLegion\Mcp\Security\HttpRequestBodyLimit;
use MonkeysLegion\Mcp\Support\JsonResponse;
use MonkeysLegion\Mcp\Server\McpServer;
use Psr\Http\Message\ResponseInterface;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Streamable HTTP transport — single endpoint for POST (JSON-RPC) and GET (SSE).
 *
 * Designed to work with any PHP SAPI (Apache, nginx+PHP-FPM, Swoole).
 * In a typical setup, you route POST/GET on `/mcp` to this transport's methods.
 */
final class StreamableHttpTransport implements TransportInterface
{
    public function __construct(
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly HttpAccessPolicy $accessPolicy = new HttpAccessPolicy(),
        private readonly HttpRequestBodyLimit $bodyLimit = new HttpRequestBodyLimit(),
    ) {}

    /**
     * Handle the current HTTP request; unlike stdio, there is no request loop.
     */
    public function start(McpServer $server): void
    {
        // HTTP transport is request-driven, not loop-driven.
        // Use handleRequest() from your HTTP framework's entry point.
        $this->handleRequest($server);
    }

    /**
     * Handle an incoming HTTP request from PHP globals.
     *
     * Reads from php://input and writes headers + body to the output buffer.
     */
    public function handleRequest(McpServer $server): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'POST') {
            $this->handlePost($server);
            return;
        }

        if ($method === 'GET') {
            $this->handleGet($server);
            return;
        }

        $rejection = $this->accessPolicy->rejection($this->requestHeaders());
        if ($rejection !== null) {
            $this->emitRejection($rejection);
            return;
        }

        // Method not allowed
        http_response_code(405);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Method not allowed. Use POST or GET.']);
    }

    /**
     * Handle a POST request containing JSON-RPC messages.
     *
     * With explicit headers, no SAPI output is emitted and access denials are thrown.
     * Omit headers to read them from PHP globals and emit the HTTP response.
     *
     * @param array<string, string|array<string>>|null $headers
     * @throws HttpAccessDeniedException
     */
    public function handlePost(
        McpServer $server,
        ?string $body = null,
        #[\SensitiveParameter] ?array $headers = null,
    ): string {
        $emit = $headers === null;
        $requestHeaders = $headers ?? $this->requestHeaders();
        $rejection = $this->accessPolicy->rejection($requestHeaders);
        if ($rejection !== null) {
            if (!$emit) {
                throw new HttpAccessDeniedException($rejection);
            }

            return $this->emitRejection($rejection);
        }

        $body = $this->bodyLimit->fromSapi($body);
        if ($body instanceof JsonResponse) {
            if (!$emit) {
                throw new HttpAccessDeniedException($body);
            }
            return $this->emitRejection($body);
        }
        if ($body === '') {
            $response = json_encode(['jsonrpc' => '2.0', 'id' => null, 'error' => [
                'code' => -32700, 'message' => 'Empty request body',
            ]]);
            if ($emit) {
                http_response_code(400);
                header('Content-Type: application/json');
                echo $response;
            }
            return $response;
        }

        // Only protocol negotiation headers belong in the JSON-RPC server.
        $mcpHeaders = [];
        foreach ($requestHeaders as $name => $value) {
            $name = strtolower($name);
            if (in_array($name, ['mcp-protocol-version', 'mcp-session-id'], true) && is_string($value)) {
                $mcpHeaders[$name] = $value;
            }
        }

        $response = $server->handleJson($body, $mcpHeaders);

        if ($emit) {
            // Send response via PHP output
            http_response_code(200);
            foreach ($server->responseHeaders() as $name => $value) {
                header("{$name}: {$value}");
            }
            echo $response;
        }

        $this->logger->debug('MCP HTTP POST handled');

        return $response;
    }

    /**
     * Handle a GET request — SSE stream for server-initiated messages.
     *
     * For the current implementation, this returns a ping to confirm connectivity.
     * Full SSE streaming (notifications/events) can be added in a future release.
     */
    public function handleGet(McpServer $server): void
    {
        $rejection = $this->accessPolicy->rejection($this->requestHeaders());
        if ($rejection !== null) {
            $this->emitRejection($rejection);
            return;
        }

        http_response_code(200);
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        header('Connection: keep-alive');
        foreach ($server->responseHeaders() as $name => $value) {
            if ($name !== 'Content-Type') {
                header("{$name}: {$value}");
            }
        }

        // Send initial connection event
        echo "event: open\n";
        echo "data: {\"type\":\"connection\",\"status\":\"connected\"}\n\n";

        if (ob_get_level()) {
            ob_flush();
        }
        flush();

        $this->logger->debug('MCP HTTP SSE stream opened');
    }

    /**
     * Extract access and protocol headers from PHP globals.
     *
     * @return array<string, string|list<string>>
     */
    private function requestHeaders(): array
    {
        $headers = [];

        // Apache/nginx expose headers as HTTP_* server variables
        $headerMap = [
            'HTTP_AUTHORIZATION'       => 'Authorization',
            'HTTP_ORIGIN'               => 'Origin',
            'HTTP_MCP_PROTOCOL_VERSION' => 'MCP-Protocol-Version',
            'HTTP_MCP_SESSION_ID'       => 'MCP-Session-Id',
        ];

        foreach ($headerMap as $serverKey => $headerName) {
            if (array_key_exists($serverKey, $_SERVER)) {
                $value = $_SERVER[$serverKey];
                $headers[$headerName] = is_string($value) ? $value : [];
            }
        }

        return $headers;
    }

    private function emitRejection(ResponseInterface $response): string
    {
        http_response_code($response->getStatusCode());
        foreach ($response->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                header("{$name}: {$value}");
            }
        }

        $body = (string) $response->getBody();
        echo $body;

        return $body;
    }
}
