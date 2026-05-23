<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Server\Handler;

use MonkeysLegion\Mcp\Contracts\HandlerInterface;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;
use MonkeysLegion\Mcp\Server\McpServer;

/**
 * Handles 'resources/read' — reads a specific resource by URI.
 */
final class ResourcesReadHandler implements HandlerInterface
{
    public function method(): string
    {
        return 'resources/read';
    }

    public function handle(string|int|null $id, array $params, McpServer $server): Response
    {
        $uri = $params['uri'] ?? '';

        if (!is_string($uri) || $uri === '') {
            return Response::invalidParams($id, 'Resource URI must be a non-empty string');
        }

        // Check static resources first
        foreach ($server->resources() as $resource) {
            if ($resource->uri === $uri) {
                return Response::success($id, [
                    'contents' => [[
                        'uri'      => $resource->uri,
                        'text'     => $resource->read(),
                        'mimeType' => $resource->mimeType,
                    ]],
                ]);
            }
        }

        // Check resource templates
        foreach ($server->resourceTemplates() as $template) {
            $matched = $template['template']->match($uri);
            if ($matched !== null) {
                $handler = $template['handler'];
                $content = $handler($matched);
                return Response::success($id, [
                    'contents' => [[
                        'uri'      => $uri,
                        'text'     => is_string($content) ? $content : json_encode($content),
                        'mimeType' => $template['template']->mimeType,
                    ]],
                ]);
            }
        }

        return Response::invalidParams($id, "Resource not found: {$uri}");
    }
}
