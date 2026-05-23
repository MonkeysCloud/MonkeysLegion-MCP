<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Server\Handler;

use MonkeysLegion\Mcp\Contracts\HandlerInterface;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;
use MonkeysLegion\Mcp\Server\McpServer;

/**
 * Handles 'resources/templates/list' — returns URI templates.
 */
final class ResourcesTemplatesListHandler implements HandlerInterface
{
    public function method(): string
    {
        return 'resources/templates/list';
    }

    public function handle(string|int|null $id, array $params, McpServer $server): Response
    {
        $templates = array_map(
            fn($entry) => $entry['template']->toArray(),
            $server->resourceTemplates(),
        );

        return Response::success($id, ['resourceTemplates' => array_values($templates)]);
    }
}
