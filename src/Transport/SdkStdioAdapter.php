<?php

declare(strict_types=1);

namespace MonkeysLegion\Mcp\Transport;

use LogicException;
use Mcp\Server\Transport\StdioTransport as SdkStdioTransport;
use MonkeysLegion\Mcp\Server\McpServer;

/** Opt-in CLI adapter for a registry of capabilities explicitly trusted by the caller. */
final class SdkStdioAdapter
{
    public function run(McpServer $registry): void
    {
        if (PHP_SAPI !== 'cli') {
            throw new LogicException('The SDK stdio adapter requires PHP CLI.');
        }
        (new SdkRegistryFactory())->create($registry, allowGatewayTools: true)->run(new SdkStdioTransport());
    }
}
