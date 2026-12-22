<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Server\Handler;

use MonkeysLegion\Mcp\Contracts\HandlerInterface;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;
use MonkeysLegion\Mcp\Server\McpServer;

/**
 * Handles 'prompts/get' — resolves a prompt with arguments.
 */
final class PromptsGetHandler implements HandlerInterface
{
    public function method(): string
    {
        return 'prompts/get';
    }

    public function handle(string|int|null $id, array $params, McpServer $server): Response
    {
        $name      = $params['name'] ?? '';
        $arguments = $params['arguments'] ?? [];

        if (!is_string($name) || $name === '') {
            return Response::invalidParams($id, 'Prompt name must be a non-empty string');
        }

        if (!is_array($arguments)) {
            $arguments = [];
        }

        $prompts = $server->prompts();
        if (!isset($prompts[$name]) || $prompts[$name]->gatewayHandler !== null) {
            return Response::invalidParams($id, "Prompt not found: {$name}");
        }

        $prompt   = $prompts[$name];
        $messages = $prompt->resolve($arguments);

        return Response::success($id, [
            'description' => $prompt->description,
            'messages'    => $messages,
        ]);
    }
}
