<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Exceptions;

/**
 * Base exception for all MCP errors.
 */
class McpException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $jsonRpcCode = -32603,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $this->jsonRpcCode, $previous);
    }
}
