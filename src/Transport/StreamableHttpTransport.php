<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Transport;

use MonkeysLegion\Mcp\Server\McpServer;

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
    ) {}

    /**
     * Start is a no-op for HTTP — use handleRequest() directly from a controller/route.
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

        // Method not allowed
        http_response_code(405);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Method not allowed. Use POST or GET.']);
    }

    /**
     * Handle a POST request containing JSON-RPC messages.
     *
     * Can also be called directly with a request body for framework integration.
     */
    public function handlePost(McpServer $server, ?string $body = null, array $headers = []): string
    {
        $body = $body ?? file_get_contents('php://input');
        if ($body === false || $body === '') {
            $response = json_encode(['jsonrpc' => '2.0', 'id' => null, 'error' => [
                'code' => -32700, 'message' => 'Empty request body',
            ]]);
            if ($headers === []) {
                http_response_code(400);
                header('Content-Type: application/json');
                echo $response;
            }
            return $response;
        }

        // Extract MCP headers from PHP globals or provided headers
        $mcpHeaders = $headers !== [] ? $headers : $this->extractMcpHeaders();

        $response = $server->handleJson($body, $mcpHeaders);

        if ($headers === []) {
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
     * Extract MCP-related headers from PHP globals.
     *
     * @return array<string, string>
     */
    private function extractMcpHeaders(): array
    {
        $headers = [];

        // Apache/nginx expose headers as HTTP_* server variables
        $headerMap = [
            'HTTP_MCP_PROTOCOL_VERSION' => 'MCP-Protocol-Version',
            'HTTP_MCP_SESSION_ID'       => 'MCP-Session-Id',
        ];

        foreach ($headerMap as $serverKey => $headerName) {
            if (isset($_SERVER[$serverKey])) {
                $headers[$headerName] = $_SERVER[$serverKey];
            }
        }

        return $headers;
    }
}
