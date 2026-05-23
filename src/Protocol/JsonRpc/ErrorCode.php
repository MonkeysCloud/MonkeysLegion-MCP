<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Protocol\JsonRpc;

/**
 * JSON-RPC 2.0 standard error codes.
 */
enum ErrorCode: int
{
    case ParseError     = -32700;
    case InvalidRequest = -32600;
    case MethodNotFound = -32601;
    case InvalidParams  = -32602;
    case InternalError  = -32603;

    /**
     * Human-readable label for the error code.
     */
    public function label(): string
    {
        return match ($this) {
            self::ParseError     => 'Parse error',
            self::InvalidRequest => 'Invalid request',
            self::MethodNotFound => 'Method not found',
            self::InvalidParams  => 'Invalid params',
            self::InternalError  => 'Internal error',
        };
    }
}
