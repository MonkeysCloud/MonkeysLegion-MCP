<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Middleware;

use MonkeysLegion\Mcp\Security\HttpAccessPolicy;
use MonkeysLegion\Mcp\Security\HttpRequestBodyLimit;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Support\JsonResponse;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * PSR-15 middleware that routes MCP requests to the McpServer.
 *
 * Mount this middleware on your MCP endpoint (default: `/mcp`).
 * It handles:
 *   - POST requests → JSON-RPC dispatch
 *   - GET  requests → SSE stream placeholder
 *   - DELETE requests → session termination
 *   - Other methods → 405 Method Not Allowed
 *
 * Reads MCP headers (MCP-Protocol-Version, MCP-Session-Id) and
 * attaches them plus the session response headers to the output.
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */
final class McpMiddleware implements MiddlewareInterface
{
    /**
     * @param McpServer $server   The MCP server instance with registered tools/resources/prompts.
     * @param string    $endpoint The URL path this middleware handles (default: /mcp).
     */
    public function __construct(
        private readonly McpServer $server,
        private readonly string $endpoint = '/mcp',
        private readonly HttpAccessPolicy $accessPolicy = new HttpAccessPolicy(),
        private readonly HttpRequestBodyLimit $bodyLimit = new HttpRequestBodyLimit(),
    ) {}

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $path = $request->getUri()->getPath();

        // Only intercept requests to our endpoint
        if ($path !== $this->endpoint) {
            return $handler->handle($request);
        }

        $rejection = $this->accessPolicy->rejection($request->getHeaders());
        if ($rejection !== null) {
            return $rejection;
        }

        $method = strtoupper($request->getMethod());

        return match ($method) {
            'POST'   => $this->handlePost($request),
            'GET'    => $this->handleGet(),
            'DELETE' => $this->handleDelete(),
            default  => new JsonResponse(
                json_encode(['error' => 'Method not allowed. Use POST, GET, or DELETE.']),
                405,
            ),
        };
    }

    /**
     * Handle POST → JSON-RPC dispatch.
     */
    private function handlePost(ServerRequestInterface $request): ResponseInterface
    {
        $body = $this->bodyLimit->fromStream($request->getBody());
        if ($body instanceof JsonResponse) {
            return $body;
        }

        if ($body === '') {
            return new JsonResponse(
                json_encode(['jsonrpc' => '2.0', 'id' => null, 'error' => [
                    'code' => -32700, 'message' => 'Empty request body',
                ]]),
                400,
            );
        }

        // Extract MCP headers from PSR-7 request
        $mcpHeaders = $this->extractMcpHeaders($request);

        // Dispatch to server
        $responseJson = $this->server->handleJson($body, $mcpHeaders);

        // Build PSR-7 response with MCP headers
        $response = new JsonResponse($responseJson, 200);

        foreach ($this->server->responseHeaders() as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }

    /**
     * Handle GET → SSE stream (connection event).
     */
    private function handleGet(): ResponseInterface
    {
        $event = "event: open\ndata: {\"type\":\"connection\",\"status\":\"connected\"}\n\n";

        $headers = [
            'Content-Type'  => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection'    => 'keep-alive',
        ];

        foreach ($this->server->responseHeaders() as $name => $value) {
            if ($name !== 'Content-Type') {
                $headers[$name] = $value;
            }
        }

        return new JsonResponse($event, 200, $headers);
    }

    /**
     * Handle DELETE → session termination.
     */
    private function handleDelete(): ResponseInterface
    {
        return new JsonResponse('', 204);
    }

    /**
     * Extract MCP-specific headers from a PSR-7 request.
     *
     * @return array<string, string>
     */
    private function extractMcpHeaders(ServerRequestInterface $request): array
    {
        $headers = [];

        $version = $request->getHeaderLine('MCP-Protocol-Version');
        if ($version !== '') {
            $headers['MCP-Protocol-Version'] = $version;
        }

        $session = $request->getHeaderLine('MCP-Session-Id');
        if ($session !== '') {
            $headers['MCP-Session-Id'] = $session;
        }

        return $headers;
    }
}
