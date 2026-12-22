<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Server\Handler;

use MonkeysLegion\Mcp\Contracts\HandlerInterface;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;
use MonkeysLegion\Mcp\Server\McpServer;

/**
 * Handles 'prompts/list' — returns all registered prompts.
 */
final class PromptsListHandler implements HandlerInterface
{
    public function method(): string
    {
        return 'prompts/list';
    }

    public function handle(string|int|null $id, array $params, McpServer $server): Response
    {
        $prompts = array_map(
            fn($prompt) => $prompt->toArray(),
            array_values(array_filter($server->prompts(), static fn ($prompt) => $prompt->gatewayHandler === null)),
        );

        return Response::success($id, ['prompts' => $prompts]);
    }
}
