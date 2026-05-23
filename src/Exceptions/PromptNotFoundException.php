<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Exceptions;

/**
 * Thrown when a requested prompt is not found.
 */
final class PromptNotFoundException extends McpException
{
    public function __construct(string $promptName)
    {
        parent::__construct("Prompt not found: {$promptName}", -32602);
    }
}
