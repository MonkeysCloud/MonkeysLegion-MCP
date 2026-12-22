<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Server\Handler;

use MonkeysLegion\Mcp\Contracts\HandlerInterface;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;
use MonkeysLegion\Mcp\Server\McpServer;

/**
 * Handles 'tools/list' — returns all registered tools.
 */
final class ToolsListHandler implements HandlerInterface
{
    public function method(): string
    {
        return 'tools/list';
    }

    public function handle(string|int|null $id, array $params, McpServer $server): Response
    {
        $tools = array_map(
            fn($tool) => $tool->toArray(),
            array_values(array_filter($server->tools(), static fn ($tool) => $tool->scopes === [] && !$tool->usesClientGateway)),
        );

        return Response::success($id, ['tools' => $tools]);
    }
}
