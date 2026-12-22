<?php

declare(strict_types=1);

use MonkeysLegion\Mcp\Middleware\SdkHttpMiddleware;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Tool\ToolResult;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

$token = getenv('ML_MCP_FIXTURE_TOKEN');
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || !is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$registry = new McpServer(new ServerInfo('ml-http-conformance-fixture', '1.0.0'));
$registry->addTool('test_simple_text', 'Return fixed text', ['type' => 'object'], static fn (): string => 'fixture');
$registry->addTool('test_error_handling', 'Return a typed tool error', ['type' => 'object'], static fn (): ToolResult => ToolResult::error('fixture error'));
$registry->addResource('static_text', 'test://static-text', 'This is the content of the static text resource.', 'text/plain');
$factory = new Psr17Factory();
$middleware = new SdkHttpMiddleware($registry, $factory, $factory, $token);
$headers = getallheaders();
$request = new ServerRequest($_SERVER['REQUEST_METHOD'], 'http://127.0.0.1' . $_SERVER['REQUEST_URI'],
    $headers, $factory->createStreamFromFile('php://input'));
$response = $middleware->process($request, new readonly class ($factory) implements RequestHandlerInterface {
    public function __construct(private Psr17Factory $factory) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->factory->createResponse(404);
    }
});

http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    foreach ($values as $value) {
        header("$name: $value", false);
    }
}
echo (string) $response->getBody();
