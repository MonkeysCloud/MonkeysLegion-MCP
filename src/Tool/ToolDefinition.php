<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tool;

/**
 * Definition of an MCP tool — an executable action exposed to AI clients.
 */
final class ToolDefinition
{
    /**
     * @param string                $name        Tool name (unique identifier)
     * @param string                $description Human-readable description
     * @param array<string, mixed>  $inputSchema JSON Schema for tool arguments
     * @param callable              $handler     Function to execute when tool is called
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly array $inputSchema,
        private readonly mixed $handler,
    ) {}

    /**
     * Execute the tool handler with the given arguments.
     *
     * @param array<string, mixed> $arguments
     */
    public function execute(array $arguments): ToolResult
    {
        try {
            $result = ($this->handler)($arguments);

            if ($result instanceof ToolResult) {
                return $result;
            }

            if (is_string($result)) {
                return ToolResult::text($result);
            }

            return ToolResult::json($result);
        } catch (\Throwable $e) {
            return ToolResult::error($e->getMessage());
        }
    }

    /**
     * Serialize to MCP tools/list format.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name'        => $this->name,
            'description' => $this->description,
            'inputSchema' => $this->inputSchema,
        ];
    }
}
