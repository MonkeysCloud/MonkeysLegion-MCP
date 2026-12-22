<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Client;

/**
 * Configuration for MCP client connections.
 */
final readonly class ClientConfig
{
    public function __construct(
        public string $serverUrl,
        public int $timeout = 30,
        public int $connectTimeout = 10,
        public string $requestedVersion = '2025-03-26',
        public array $headers = [],
        public ?InputHandlers $inputHandlers = null,
    ) {}
}
