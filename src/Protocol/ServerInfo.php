<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Protocol;

/**
 * MCP server identity information.
 */
final readonly class ServerInfo
{
    public function __construct(
        public string $name = 'MonkeysLegion-MCP',
        public string $version = '1.0.0',
    ) {}

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'version' => $this->version];
    }
}
