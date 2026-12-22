<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Server;

use MonkeysLegion\Mcp\Contracts\HandlerInterface;
use MonkeysLegion\Mcp\Prompt\PromptDefinition;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Message;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;
use MonkeysLegion\Mcp\Protocol\ProtocolVersion;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Resource\ResourceDefinition;
use MonkeysLegion\Mcp\Resource\ResourceTemplate;
use MonkeysLegion\Mcp\Server\Handler\InitializeHandler;
use MonkeysLegion\Mcp\Server\Handler\PingHandler;
use MonkeysLegion\Mcp\Server\Handler\PromptsGetHandler;
use MonkeysLegion\Mcp\Server\Handler\PromptsListHandler;
use MonkeysLegion\Mcp\Server\Handler\ResourcesListHandler;
use MonkeysLegion\Mcp\Server\Handler\ResourcesReadHandler;
use MonkeysLegion\Mcp\Server\Handler\ResourcesTemplatesListHandler;
use MonkeysLegion\Mcp\Server\Handler\ToolsCallHandler;
use MonkeysLegion\Mcp\Server\Handler\ToolsListHandler;
use MonkeysLegion\Mcp\Tool\ToolDefinition;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * MCP Server — the central registry of tools, resources, and prompts.
 *
 * Handles JSON-RPC dispatch, protocol version negotiation, and session management.
 */
final class McpServer
{
    /** @var array<string, ToolDefinition> */
    private array $tools = [];

    /** @var array<string, ResourceDefinition> */
    private array $resources = [];

    /** @var array<string, array{template: ResourceTemplate, handler: callable}> */
    private array $resourceTemplates = [];

    /** @var array<string, PromptDefinition> */
    private array $prompts = [];

    /** @var array<string, HandlerInterface> */
    private array $handlers = [];

    private ProtocolVersion $protocolVersion;
    private ?string $sessionId = null;

    public function __construct(
        private readonly ServerInfo $serverInfo = new ServerInfo(),
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
        $this->protocolVersion = ProtocolVersion::from(ProtocolVersion::LATEST);

        // Register default handlers
        $this->registerHandler(new InitializeHandler());
        $this->registerHandler(new PingHandler());
        $this->registerHandler(new ToolsListHandler());
        $this->registerHandler(new ToolsCallHandler());
        $this->registerHandler(new ResourcesListHandler());
        $this->registerHandler(new ResourcesReadHandler());
        $this->registerHandler(new ResourcesTemplatesListHandler());
        $this->registerHandler(new PromptsListHandler());
        $this->registerHandler(new PromptsGetHandler());
    }

    // ── Registration API ─────────────────────────────────────

    /**
     * Register a tool.
     *
     * @param array<string, mixed> $inputSchema JSON Schema for tool arguments
     */
    public function addTool(
        string $name,
        string $description,
        array $inputSchema,
        callable $handler,
        array $scopes = [],
        bool $reportsProgress = false,
    ): self {
        $this->tools[$name] = new ToolDefinition(
            name: $name,
            description: $description,
            inputSchema: $inputSchema,
            handler: $handler,
            scopes: $scopes,
            reportsProgress: $reportsProgress,
        );
        $this->logger->debug("Registered MCP tool: {$name}");
        return $this;
    }

    /**
     * Register an SDK-only tool with an explicit, request-scoped client gateway.
     *
     * @param array<string, mixed> $inputSchema
     * @param callable(array<string, mixed>, \Mcp\Server\ClientGateway, \Mcp\Server\RequestContext): mixed $handler
     * @param list<string> $scopes
     */
    public function addGatewayTool(string $name, string $description, array $inputSchema, callable $handler, array $scopes = []): self
    {
        return $this->addToolDefinition(new ToolDefinition(
            $name, $description, $inputSchema, $handler, $scopes, usesClientGateway: true,
        ));
    }

    /**
     * Register a tool from a ToolDefinition.
     */
    public function addToolDefinition(ToolDefinition $tool): self
    {
        $this->tools[$tool->name] = $tool;
        $this->logger->debug("Registered MCP tool: {$tool->name}");
        return $this;
    }

    /**
     * Register a static resource.
     */
    public function addResource(
        string $name,
        string $uri,
        string $content,
        string $mimeType = 'text/plain',
        ?string $description = null,
    ): self {
        $this->resources[$name] = new ResourceDefinition(
            name: $name,
            uri: $uri,
            mimeType: $mimeType,
            description: $description,
            content: $content,
        );
        $this->logger->debug("Registered MCP resource: {$name}");
        return $this;
    }

    /**
     * Register a resource definition directly.
     */
    public function addResourceDefinition(ResourceDefinition $resource): self
    {
        $this->resources[$resource->name] = $resource;
        $this->logger->debug("Registered MCP resource: {$resource->name}");
        return $this;
    }

    /**
     * Register a resource template with a dynamic handler.
     */
    public function addResourceTemplate(ResourceTemplate $template, callable $handler): self
    {
        $this->resourceTemplates[$template->name] = [
            'template' => $template,
            'handler'  => $handler,
        ];
        $this->logger->debug("Registered MCP resource template: {$template->name}");
        return $this;
    }

    /**
     * Register a prompt.
     */
    public function addPrompt(PromptDefinition $prompt): self
    {
        $this->prompts[$prompt->name] = $prompt;
        $this->logger->debug("Registered MCP prompt: {$prompt->name}");
        return $this;
    }

    /**
     * Register a custom handler (overrides built-in handlers for the same method).
     */
    public function registerHandler(HandlerInterface $handler): self
    {
        $this->handlers[$handler->method()] = $handler;
        return $this;
    }

    // ── Request Handling ─────────────────────────────────────

    /**
     * Handle a JSON-RPC request array.
     *
     * @param array<string, mixed>  $request
     * @param array<string, string> $headers Request headers (for version/session negotiation)
     *
     * @return array<string, mixed>
     */
    public function handle(array $request, array $headers = []): array
    {
        $this->processHeaders($headers);

        try {
            $message = Message::fromArray($request);
        } catch (\InvalidArgumentException) {
            return Response::parseError('Invalid JSON-RPC message')->toArray();
        }

        return $this->dispatch($message)->toArray();
    }

    /**
     * Handle a raw JSON string (single or batch).
     *
     * @param array<string, string> $headers Request headers
     *
     * @return string JSON response string
     */
    public function handleJson(string $json, array $headers = []): string
    {
        $this->processHeaders($headers);

        try {
            $parsed = Message::fromJson($json);
        } catch (\JsonException) {
            return json_encode(Response::parseError()->toArray(), JSON_THROW_ON_ERROR);
        } catch (\InvalidArgumentException) {
            return json_encode(Response::parseError('Invalid JSON-RPC message')->toArray(), JSON_THROW_ON_ERROR);
        }

        // Batch request
        if (is_array($parsed)) {
            $responses = [];
            foreach ($parsed as $message) {
                $response = $this->dispatch($message);
                // Only include responses for requests (not notifications)
                if ($message->isRequest) {
                    $responses[] = $response->toArray();
                }
            }
            return json_encode($responses, JSON_THROW_ON_ERROR);
        }

        return json_encode($this->dispatch($parsed)->toArray(), JSON_THROW_ON_ERROR);
    }

    // ── Accessors ────────────────────────────────────────────

    /**
     * @return array<string, ToolDefinition>
     */
    public function tools(): array
    {
        return $this->tools;
    }

    /**
     * @return array<string, ResourceDefinition>
     */
    public function resources(): array
    {
        return $this->resources;
    }

    /**
     * @return array<string, array{template: ResourceTemplate, handler: callable}>
     */
    public function resourceTemplates(): array
    {
        return $this->resourceTemplates;
    }

    /**
     * @return array<string, PromptDefinition>
     */
    public function prompts(): array
    {
        return $this->prompts;
    }

    public function protocolVersion(): ProtocolVersion
    {
        return $this->protocolVersion;
    }

    public function serverInfo(): ServerInfo
    {
        return $this->serverInfo;
    }

    public function sessionId(): ?string
    {
        return $this->sessionId;
    }

    // ── Protocol Negotiation ─────────────────────────────────

    /**
     * Negotiate protocol version with the client.
     */
    public function negotiateVersion(string $requested): void
    {
        $this->protocolVersion = ProtocolVersion::negotiate($requested);
    }

    /**
     * Generate a new session ID.
     */
    public function generateSessionId(): void
    {
        $this->sessionId = bin2hex(random_bytes(16));
    }

    /**
     * Get response headers for the Streamable HTTP transport.
     *
     * @return array<string, string>
     */
    public function responseHeaders(): array
    {
        $headers = [
            'Content-Type'         => 'application/json',
            'MCP-Protocol-Version' => $this->protocolVersion->value,
        ];

        if ($this->sessionId !== null) {
            $headers['MCP-Session-Id'] = $this->sessionId;
        }

        return $headers;
    }

    // ── Internal ─────────────────────────────────────────────

    /**
     * Dispatch a message to the appropriate handler.
     */
    private function dispatch(Message $message): Response
    {
        $handler = $this->handlers[$message->method] ?? null;

        if ($handler === null) {
            $this->logger->warning("Unknown MCP method: {$message->method}");
            return Response::methodNotFound($message->id, $message->method);
        }

        $this->logger->debug("Dispatching MCP method: {$message->method}");

        try {
            return $handler->handle($message->id, $message->params, $this);
        } catch (\Throwable $e) {
            $this->logger->error("MCP handler error: {$e->getMessage()}", [
                'method'    => $message->method,
                'exception' => $e,
            ]);
            return Response::internalError($message->id, $e->getMessage());
        }
    }

    /**
     * Process incoming HTTP headers for version and session negotiation.
     *
     * @param array<string, string> $headers
     */
    private function processHeaders(array $headers): void
    {
        $version = $headers['MCP-Protocol-Version']
            ?? $headers['mcp-protocol-version']
            ?? null;

        if ($version !== null) {
            $this->negotiateVersion($version);
        }

        $session = $headers['MCP-Session-Id']
            ?? $headers['mcp-session-id']
            ?? null;

        if ($session !== null) {
            $this->sessionId = $session;
        }
    }
}
