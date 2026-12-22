<?php

declare(strict_types=1);

namespace MonkeysLegion\Mcp\Transport;

use LogicException;
use Mcp\Schema\Prompt;
use Mcp\Schema\ResourceDefinition as SdkResource;
use Mcp\Schema\ResourceTemplate as SdkTemplate;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\Result\InputRequiredResult;
use Mcp\Schema\Result\ReadResourceResult;
use Mcp\Schema\Tool;
use Mcp\Server\Authorization\AccessToken;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\PromptHandlerInterface;
use Mcp\Server\Handler\ResourceHandlerInterface;
use Mcp\Server\Handler\ResourceTemplateHandlerInterface;
use Mcp\Server\Handler\ToolHandlerInterface;
use Mcp\Server\RequestContext;
use Mcp\Server\Server;
use Mcp\Server\Stateless\OriginatingRequestBinder;
use MonkeysLegion\Mcp\Prompt\PromptDefinition;
use MonkeysLegion\Mcp\Resource\ResourceDefinition;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Tool\ToolDefinition;
use Psr\Log\LoggerInterface;

/** @internal Maps an explicitly trusted application registry to a fresh SDK server. */
final class SdkRegistryFactory
{
    public function create(
        McpServer $registry,
        ?AccessToken $token = null,
        ?SdkHttpSessions $sessions = null,
        ?LoggerInterface $audit = null,
        bool $allowGatewayTools = false,
        #[\SensitiveParameter] ?string $requestStateKey = null,
    ): Server
    {
        if (!class_exists(Server::class) || !method_exists(\Mcp\Server\Builder::class, 'add')) {
            throw new LogicException('Install mcp/sdk ~0.10.0 to use the SDK adapters.');
        }

        $info = $registry->serverInfo();
        $builder = Server::builder()->setServerInfo($info->name, $info->version);
        if ($sessions !== null) {
            $builder->setSession($sessions->store)->setSessionLock($sessions->lock);
        }
        if ($requestStateKey !== null) {
            $builder->setRequestState($requestStateKey, binder: new OriginatingRequestBinder());
        }
        foreach ($registry->tools() as $tool) {
            if ((!$allowGatewayTools && $tool->usesClientGateway)
                || array_diff($tool->scopes, $token?->getScopes() ?? []) !== []) {
                continue;
            }
            if ($tool->usesClientGateway) {
                $builder->addTool(
                    static function (RequestContext $context) use ($tool, $token, $audit): CallToolResult|InputRequiredResult {
                        $request = $context->getRequest();
                        if (!$request instanceof CallToolRequest) {
                            throw new LogicException('Expected an MCP tool call.');
                        }
                        $result = $tool->executeWithGateway($request->arguments, $context);
                        return $result instanceof InputRequiredResult ? $result
                            : self::completeTool($tool, $request->arguments, $result, $token, $audit);
                    },
                    name: $tool->name, description: $tool->description, inputSchema: $tool->inputSchema,
                );
                continue;
            }
            $builder->add(Tool::fromArray($tool->toArray()), new class ($tool, $token, $audit) implements ToolHandlerInterface {
                public function __construct(
                    private readonly ToolDefinition $tool,
                    private readonly ?AccessToken $token,
                    private readonly ?LoggerInterface $audit,
                ) {}

                public function execute(array $arguments, ClientGateway $gateway): CallToolResult
                {
                    $result = $this->tool->execute($arguments, $gateway->progress(...));
                    $output = $result->toArray();
                    $this->audit?->info('mcp.tool.executed', [
                        'tool' => $this->tool->name,
                        'principal_hash' => $this->token === null ? null : hash('sha256', $this->token->getPrincipal()),
                        'arguments_hash' => hash('sha256', json_encode($arguments, JSON_THROW_ON_ERROR)),
                        'status' => ($output['isError'] ?? false) ? 'error' : 'success',
                    ]);
                    return CallToolResult::fromArray($output);
                }
            });
        }
        foreach ($registry->resources() as $resource) {
            $builder->add(SdkResource::fromArray($resource->toArray()), new class ($resource) implements ResourceHandlerInterface {
                public function __construct(private readonly ResourceDefinition $resource) {}

                public function read(string $uri, ClientGateway $gateway): ReadResourceResult
                {
                    return ReadResourceResult::fromArray(['contents' => [$this->resource->contents()]]);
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
            if (!$allowGatewayTools && $prompt->gatewayHandler !== null) {
                continue;
            }
            $builder->add(Prompt::fromArray($prompt->toArray()), new class ($prompt) implements PromptHandlerInterface {
                public function __construct(private readonly PromptDefinition $prompt) {}

                public function get(array $arguments, ClientGateway $gateway): array|InputRequiredResult
                {
                    return $this->prompt->resolveWithGateway($arguments, $gateway);
                }
            });
        }
        return $builder->build();
    }

    private static function completeTool(
        ToolDefinition $tool,
        array $arguments,
        \MonkeysLegion\Mcp\Tool\ToolResult $result,
        ?AccessToken $token,
        ?LoggerInterface $audit,
    ): CallToolResult {
        $output = $result->toArray();
        $audit?->info('mcp.tool.executed', [
            'tool' => $tool->name,
            'principal_hash' => $token === null ? null : hash('sha256', $token->getPrincipal()),
            'arguments_hash' => hash('sha256', json_encode($arguments, JSON_THROW_ON_ERROR)),
            'status' => ($output['isError'] ?? false) ? 'error' : 'success',
        ]);
        return CallToolResult::fromArray($output);
    }
}
