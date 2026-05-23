<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Transport;

use MonkeysLegion\Mcp\Server\McpServer;

/**
 * Contract for MCP transport layers.
 */
interface TransportInterface
{
    /**
     * Start the transport, processing incoming messages with the server.
     */
    public function start(McpServer $server): void;
}
