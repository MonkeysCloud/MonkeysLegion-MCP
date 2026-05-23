<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Server\Handler;

use MonkeysLegion\Mcp\Contracts\HandlerInterface;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;
use MonkeysLegion\Mcp\Server\McpServer;

/**
 * Handles the MCP 'ping' method.
 */
final class PingHandler implements HandlerInterface
{
    public function method(): string
    {
        return 'ping';
    }

    public function handle(string|int|null $id, array $params, McpServer $server): Response
    {
        return Response::success($id, []);
    }
}
