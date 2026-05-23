<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Contracts;

use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;
use MonkeysLegion\Mcp\Server\McpServer;

/**
 * Contract for MCP server method handlers.
 *
 * Each handler processes a single JSON-RPC method (e.g., "tools/list").
 */
interface HandlerInterface
{
    /**
     * The JSON-RPC method name this handler responds to.
     */
    public function method(): string;

    /**
     * Handle the JSON-RPC request.
     *
     * @param string|int|null      $id     Request ID
     * @param array<string, mixed> $params Request parameters
     * @param McpServer            $server Server instance for accessing registered capabilities
     */
    public function handle(string|int|null $id, array $params, McpServer $server): Response;
}
