<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Exceptions;

/**
 * Thrown on invalid MCP requests (malformed JSON-RPC, missing params).
 */
final class InvalidRequestException extends McpException
{
    public function __construct(string $message)
    {
        parent::__construct($message, -32600);
    }
}
