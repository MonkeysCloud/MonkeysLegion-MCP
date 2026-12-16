<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Exceptions;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/** An access denial to return when integrating the HTTP transport without PHP's SAPI output. */
final class HttpAccessDeniedException extends RuntimeException
{
    public function __construct(public readonly ResponseInterface $response)
    {
        parent::__construct('MCP HTTP access denied', $response->getStatusCode());
    }
}
