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
        public readonly array $scopes = [],
        public readonly bool $reportsProgress = false,
    ) {
        if (!array_is_list($scopes)) {
            throw new \InvalidArgumentException('Tool scopes must be a list.');
        }
        foreach ($scopes as $scope) {
            if (!is_string($scope) || !preg_match('/\A[\x21\x23-\x5B\x5D-\x7E]+\z/', $scope)) {
                throw new \InvalidArgumentException('Invalid OAuth tool scope.');
            }
        }
    }

    /**
     * Execute the tool handler with the given arguments.
     *
     * @param array<string, mixed> $arguments
     */
    public function execute(array $arguments, ?callable $progress = null): ToolResult
    {
        try {
            $result = $this->reportsProgress
                ? ($this->handler)($arguments, $progress ?? static function (): void {})
                : ($this->handler)($arguments);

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
