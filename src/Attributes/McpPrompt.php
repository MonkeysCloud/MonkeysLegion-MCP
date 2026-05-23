<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Attributes;

use Attribute;

/**
 * Marks a method as an MCP prompt template.
 *
 * The method must return an array of messages or a PromptDefinition.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class McpPrompt
{
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $description = null,
    ) {}
}
