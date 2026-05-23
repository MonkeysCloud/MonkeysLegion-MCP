<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Exceptions;

/**
 * Thrown on transport-level errors (stdio, HTTP).
 */
final class TransportException extends McpException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, -32603, $previous);
    }
}
