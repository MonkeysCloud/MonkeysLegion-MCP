<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Attributes;

use Attribute;

/**
 * Marks a method or class as an MCP tool — an executable action for AI clients.
 *
 * When placed on a method, that method becomes a callable MCP tool.
 * When placed on a class, all public methods become tools (unless individually excluded).
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
final class McpTool
{
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $description = null,
        public readonly array $scopes = [],
    ) {}
}
