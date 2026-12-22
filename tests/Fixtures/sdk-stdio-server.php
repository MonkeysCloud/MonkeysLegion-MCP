<?php

declare(strict_types=1);

use MonkeysLegion\Mcp\Attributes\McpParam;
use MonkeysLegion\Mcp\Attributes\McpPrompt;
use MonkeysLegion\Mcp\Attributes\McpResource;
use MonkeysLegion\Mcp\Attributes\McpTool;
use MonkeysLegion\Mcp\Discovery\AttributeScanner;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Resource\ResourceTemplate;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Tool\ToolResult;
use MonkeysLegion\Mcp\Transport\SdkStdioAdapter;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$registry = new McpServer(new ServerInfo('ml-stdio-fixture', '1.2.3'));
AttributeScanner::scan($registry, [new class ('welcome') {
    public function __construct(private readonly string $prefix) {}

    #[McpTool(name: 'greet', description: 'Greet a caller')]
    public function greet(#[McpParam(description: 'Caller name')] string $name): string
    {
        return "$this->prefix, $name";
    }

    #[McpTool(name: 'failure')]
    public function failure(): ToolResult
    {
        return ToolResult::error('fixture error');
    }

    #[McpResource(uri: 'fixture://static', name: 'static_fixture')]
    public function resource(array $params): string
    {
        return $this->prefix;
    }

    #[McpPrompt(name: 'introduction')]
    public function introduction(array $params): array
    {
        return [
            'arguments' => ['name' => ['description' => 'Caller name', 'required' => true]],
            'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => 'Introduce {name}']]],
        ];
    }

    public function notExposed(): string
    {
        return 'ordinary method';
    }
}]);
$registry->addResourceTemplate(new ResourceTemplate('fixture://items/{id}', 'items', 'application/json'),
    static fn (array $params): array => ['id' => $params['id']]);
if (($argv[1] ?? '') === '--gateway') {
    (require __DIR__ . '/gateway-tools.php')($registry);
}
(new SdkStdioAdapter())->run($registry);
