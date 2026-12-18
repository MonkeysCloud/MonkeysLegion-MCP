<?php

declare(strict_types=1);

namespace MonkeysLegion\Mcp\Transport;

use LogicException;
use Mcp\Schema\Prompt;
use Mcp\Schema\ResourceDefinition as SdkResource;
use Mcp\Schema\ResourceTemplate as SdkTemplate;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\Result\ReadResourceResult;
use Mcp\Schema\Tool;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\PromptHandlerInterface;
use Mcp\Server\Handler\ResourceHandlerInterface;
use Mcp\Server\Handler\ResourceTemplateHandlerInterface;
use Mcp\Server\Handler\ToolHandlerInterface;
use Mcp\Server\Server;
use Mcp\Server\Transport\StdioTransport as SdkStdioTransport;
use MonkeysLegion\Mcp\Prompt\PromptDefinition;
use MonkeysLegion\Mcp\Resource\ResourceDefinition;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Tool\ToolDefinition;

/** Opt-in CLI adapter for a registry of capabilities explicitly trusted by the caller. */
final class SdkStdioAdapter
{
    public function run(McpServer $registry): void
    {
        if (PHP_SAPI !== 'cli') {
            throw new LogicException('The SDK stdio adapter requires PHP CLI.');
        }
        if (!class_exists(Server::class) || !method_exists(\Mcp\Server\Builder::class, 'add')) {
            throw new LogicException('Install mcp/sdk ~0.10.0 to use the SDK stdio adapter.');
        }

        $info = $registry->serverInfo();
        $builder = Server::builder()->setServerInfo($info->name, $info->version);
        foreach ($registry->tools() as $tool) {
            $builder->add(Tool::fromArray($tool->toArray()), new class ($tool) implements ToolHandlerInterface {
                public function __construct(private readonly ToolDefinition $tool) {}

                public function execute(array $arguments, ClientGateway $gateway): CallToolResult
                {
                    return CallToolResult::fromArray($this->tool->execute($arguments)->toArray());
                }
            });
        }
        foreach ($registry->resources() as $resource) {
            $builder->add(SdkResource::fromArray($resource->toArray()), new class ($resource) implements ResourceHandlerInterface {
                public function __construct(private readonly ResourceDefinition $resource) {}

                public function read(string $uri, ClientGateway $gateway): ReadResourceResult
                {
                    return ReadResourceResult::fromArray(['contents' => [[
                        'uri' => $uri, 'mimeType' => $this->resource->mimeType, 'text' => $this->resource->read(),
                    ]]]);
                }
            });
        }
        foreach ($registry->resourceTemplates() as ['template' => $template, 'handler' => $handler]) {
            $builder->add(SdkTemplate::fromArray($template->toArray()), new class ($handler, $template->mimeType) implements ResourceTemplateHandlerInterface {
                public function __construct(private readonly mixed $handler, private readonly string $mimeType) {}

                public function read(string $uri, array $variables, ClientGateway $gateway): ReadResourceResult
                {
                    $content = ($this->handler)($variables);
                    return ReadResourceResult::fromArray(['contents' => [[
                        'uri' => $uri,
                        'mimeType' => $this->mimeType,
                        'text' => is_string($content) ? $content : json_encode($content, JSON_THROW_ON_ERROR),
                    ]]]);
                }
            });
        }
        foreach ($registry->prompts() as $prompt) {
            $builder->add(Prompt::fromArray($prompt->toArray()), new class ($prompt) implements PromptHandlerInterface {
                public function __construct(private readonly PromptDefinition $prompt) {}

                public function get(array $arguments, ClientGateway $gateway): array
                {
                    return $this->prompt->resolve($arguments);
                }
            });
        }
        $builder->build()->run(new SdkStdioTransport());
    }
}
