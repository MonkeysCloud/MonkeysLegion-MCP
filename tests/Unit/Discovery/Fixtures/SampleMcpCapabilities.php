<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Discovery\Fixtures;

use MonkeysLegion\Mcp\Attributes\McpParam;
use MonkeysLegion\Mcp\Attributes\McpPrompt;
use MonkeysLegion\Mcp\Attributes\McpResource;
use MonkeysLegion\Mcp\Attributes\McpTool;
use MonkeysLegion\Mcp\Prompt\PromptDefinition;

/**
 * Fixture class with MCP attributes for testing the AttributeScanner.
 */
class SampleMcpCapabilities
{
    /**
     * Add two numbers together.
     */
    #[McpTool(name: 'calculator_add', description: 'Add two numbers')]
    public function add(
        #[McpParam(description: 'First number')]
        int $a,
        #[McpParam(description: 'Second number')]
        int $b,
    ): int {
        return $a + $b;
    }

    /**
     * Multiply two numbers.
     */
    #[McpTool]
    public function multiply(int $x, int $y): int
    {
        return $x * $y;
    }

    #[McpResource(uri: 'app://version', name: 'app_version', mimeType: 'text/plain', description: 'App version')]
    public function version(array $params = []): string
    {
        return '1.0.0';
    }

    #[McpPrompt(name: 'greeting', description: 'Generate a greeting')]
    public function greetingPrompt(array $params = []): PromptDefinition
    {
        return new PromptDefinition(
            name: 'greeting',
            description: 'Generate a greeting',
            arguments: ['name' => ['description' => 'Person name', 'required' => true]],
            messages: [
                ['role' => 'user', 'content' => ['type' => 'text', 'text' => 'Say hello to {name}']],
            ],
        );
    }
}
