<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Server\Handler;

use MonkeysLegion\Mcp\Contracts\HandlerInterface;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;
use MonkeysLegion\Mcp\Server\McpServer;

/**
 * Handles the MCP 'initialize' handshake.
 */
final class InitializeHandler implements HandlerInterface
{
    public function method(): string
    {
        return 'initialize';
    }

    public function handle(string|int|null $id, array $params, McpServer $server): Response
    {
        // Negotiate protocol version from client request
        $requestedVersion = $params['protocolVersion'] ?? null;
        if (is_string($requestedVersion)) {
            $server->negotiateVersion($requestedVersion);
        }

        // Generate a new session ID
        $server->generateSessionId();

        // Build capabilities based on negotiated version
        $capabilities = [
            'tools'     => ['listChanged' => false],
            'resources' => ['listChanged' => false],
        ];

        if ($server->protocolVersion()->supportsPrompts()) {
            $capabilities['prompts'] = ['listChanged' => false];
        }

        return Response::success($id, [
            'protocolVersion' => $server->protocolVersion()->value,
            'capabilities'    => $capabilities,
            'serverInfo'      => $server->serverInfo()->toArray(),
        ]);
    }
}
