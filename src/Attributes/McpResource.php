<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Attributes;

use Attribute;

/**
 * Marks a method as an MCP resource provider.
 *
 * The method must return a string (the resource content).
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class McpResource
{
    public function __construct(
        public readonly string $uri,
        public readonly ?string $name = null,
        public readonly string $mimeType = 'text/plain',
        public readonly ?string $description = null,
    ) {}
}
