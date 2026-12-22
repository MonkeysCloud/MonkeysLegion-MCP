<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Server\Handler;

use MonkeysLegion\Mcp\Contracts\HandlerInterface;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Validation\SchemaValidator;

/**
 * Handles 'tools/call' — executes a registered tool.
 */
final class ToolsCallHandler implements HandlerInterface
{
    public function method(): string
    {
        return 'tools/call';
    }

    public function handle(string|int|null $id, array $params, McpServer $server): Response
    {
        $name      = $params['name'] ?? '';
        $arguments = $params['arguments'] ?? [];

        if (!is_string($name) || $name === '') {
            return Response::invalidParams($id, 'Tool name must be a non-empty string');
        }

        if (!is_array($arguments)) {
            return Response::invalidParams($id, 'Tool arguments must be an object');
        }

        $tools = $server->tools();
        if (!isset($tools[$name]) || $tools[$name]->scopes !== [] || $tools[$name]->usesClientGateway) {
            return Response::invalidParams($id, "Unknown tool: {$name}");
        }

        $tool = $tools[$name];

        // Validate arguments against the tool's input schema
        $validationError = SchemaValidator::validate($arguments, $tool->inputSchema);
        if ($validationError !== null) {
            return Response::invalidParams($id, "Invalid arguments: {$validationError}");
        }

        $result = $tool->execute($arguments);

        return Response::success($id, $result->toArray());
    }
}
