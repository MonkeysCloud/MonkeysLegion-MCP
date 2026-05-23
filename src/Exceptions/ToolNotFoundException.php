<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Exceptions;

/**
 * Thrown when a requested tool is not registered.
 */
final class ToolNotFoundException extends McpException
{
    public function __construct(string $toolName)
    {
        parent::__construct("Unknown tool: {$toolName}", -32602);
    }
}
