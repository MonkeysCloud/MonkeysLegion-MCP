<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tool;

use Mcp\Schema\Result\InputRequiredResult;
use Mcp\Server\RequestContext;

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
        public readonly bool $usesClientGateway = false,
    ) {
        if ($reportsProgress && $usesClientGateway) {
            throw new \InvalidArgumentException('A gateway tool reports progress through the gateway.');
        }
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
        if ($this->usesClientGateway) {
            return ToolResult::error('This tool requires an SDK client gateway.');
        }
        try {
            $result = $this->reportsProgress
                ? ($this->handler)($arguments, $progress ?? static function (): void {})
                : ($this->handler)($arguments);

            return self::normalize($result);
        } catch (\Throwable $e) {
            return ToolResult::error($e->getMessage());
        }
    }

    /** @internal Invoked only by SDK adapters after validation and scope checks. */
    public function executeWithGateway(array $arguments, RequestContext $context): ToolResult|InputRequiredResult
    {
        // The SDK handles protocol exceptions and fiber unwinding on this path.
        $result = ($this->handler)($arguments, $context->getClientGateway(), $context);
        return $result instanceof InputRequiredResult ? $result : self::normalize($result);
    }

    private static function normalize(mixed $result): ToolResult
    {
        return match (true) {
            $result instanceof ToolResult => $result,
            is_string($result) => ToolResult::text($result),
            default => ToolResult::json($result),
        };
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
