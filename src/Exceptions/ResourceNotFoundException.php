<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Exceptions;

/**
 * Thrown when a requested resource is not found.
 */
final class ResourceNotFoundException extends McpException
{
    public function __construct(string $uri)
    {
        parent::__construct("Resource not found: {$uri}", -32602);
    }
}
