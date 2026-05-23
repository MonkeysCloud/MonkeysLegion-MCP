<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Attributes;

use Attribute;

/**
 * Provides metadata for an MCP tool parameter.
 *
 * Used by the SchemaGenerator to enrich JSON Schema output.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final class McpParam
{
    public function __construct(
        public readonly ?string $description = null,
        public readonly bool $required = true,
    ) {}
}
