<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Server\Handler;

use MonkeysLegion\Mcp\Contracts\HandlerInterface;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;
use MonkeysLegion\Mcp\Server\McpServer;

/**
 * Handles 'resources/list' — returns all registered resources.
 */
final class ResourcesListHandler implements HandlerInterface
{
    public function method(): string
    {
        return 'resources/list';
    }

    public function handle(string|int|null $id, array $params, McpServer $server): Response
    {
        $resources = array_map(
            fn($res) => $res->toArray(),
            array_values($server->resources()),
        );

        return Response::success($id, ['resources' => $resources]);
    }
}
