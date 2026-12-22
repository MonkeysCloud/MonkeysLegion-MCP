<?php

declare(strict_types=1);

use Firebase\JWT\Key;
use Mcp\Server\Session\FileSessionLock;
use Mcp\Server\Session\FileSessionStore;
use Mcp\Server\Transport\Http\OAuth\JwtTokenValidator;
use Mcp\Server\Transport\Http\OAuth\ProtectedResourceMetadata;
use MonkeysLegion\Mcp\Middleware\SdkHttpMiddleware;
use MonkeysLegion\Mcp\Prompt\PromptDefinition;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Resource\ResourceDefinition;
use MonkeysLegion\Mcp\Resource\ResourceTemplate;
use MonkeysLegion\Mcp\Security\SdkOAuthResource;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Transport\SdkHttpSessions;
use MonkeysLegion\Mcp\Tool\ToolResult;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

$key = getenv('ML_MCP_FIXTURE_KEY');
$state = getenv('ML_MCP_FIXTURE_SESSIONS');
$port = (int) ($_SERVER['SERVER_PORT'] ?? 0);
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' || $port < 1
    || !is_string($key) || !preg_match('/\A[a-f0-9]{128}\z/', $key) || !is_string($state) || !is_dir($state)) {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$registry = new McpServer(new ServerInfo('ml-http-conformance-fixture', '1.0.0'));
$registry->addTool('test_simple_text', 'Return fixed text', ['type' => 'object'], static fn (): string => 'fixture', scopes: ['fixture:read']);
$registry->addTool('test_error_handling', 'Return a typed tool error', ['type' => 'object'], static fn (): ToolResult => ToolResult::error('fixture error'));
$registry->addTool('json_schema_2020_12_tool', 'Advertise a JSON Schema 2020-12 contract', [
    '$schema' => 'https://json-schema.org/draft/2020-12/schema',
    'type' => 'object',
    '$defs' => ['address' => ['$anchor' => 'addressDef', 'type' => 'object']],
    'properties' => [
        'address' => ['$ref' => '#/$defs/address'],
        'contactMethod' => ['enum' => ['phone', 'email']],
        'phone' => ['type' => 'string'],
        'email' => ['type' => 'string'],
    ],
    'allOf' => [['anyOf' => [['required' => ['phone']], ['required' => ['email']]]]],
    'if' => ['properties' => ['contactMethod' => ['const' => 'phone']], 'required' => ['contactMethod']],
    'then' => ['required' => ['phone']],
    'else' => ['required' => ['email']],
    'additionalProperties' => false,
], static fn (): string => 'ok');
$registry->addResource('static_text', 'test://static-text', 'This is the content of the static text resource.', 'text/plain');
$registry->addResourceTemplate(new ResourceTemplate('test://template/{id}/data', 'fixture_data', 'application/json'),
    static fn (array $variables): array => ['id' => $variables['id'], 'templateTest' => true, 'data' => 'Data for ID: ' . $variables['id']]);
$registry->addPrompt(new PromptDefinition('test_simple_prompt', 'Fixed fixture prompt', messages: [
    ['role' => 'user', 'content' => ['type' => 'text', 'text' => 'This is a simple prompt for testing.']],
]));
$registry->addPrompt(new PromptDefinition('test_prompt_with_arguments', 'Interpolate two fixture arguments', arguments: [
    'arg1' => ['description' => 'First test argument', 'required' => true],
    'arg2' => ['description' => 'Second test argument', 'required' => true],
], messages: [
    ['role' => 'user', 'content' => ['type' => 'text', 'text' => "Prompt with arguments: arg1='{arg1}', arg2='{arg2}'"]],
]));
$registry->addTool('test_tool_with_progress', 'Report deterministic progress', ['type' => 'object'],
    static function (array $args, callable $progress): string {
        foreach ([0, 50, 100] as $value) {
            $progress($value, 100);
        }
        return 'fixture complete';
    }, scopes: ['fixture:read'], reportsProgress: true);
$png = ['type' => 'image', 'mimeType' => 'image/png',
    'data' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aB9sAAAAASUVORK5CYII='];
$registry->addResourceDefinition(new ResourceDefinition('static_binary', 'test://static-binary', 'image/png',
    content: base64_decode($png['data'], true), binary: true));
$pcm = str_repeat("\0", 160);
$wave = 'RIFF' . pack('V', 36 + strlen($pcm)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8)
    . 'data' . pack('V', strlen($pcm)) . $pcm;
$embedded = ['type' => 'resource', 'resource' => ['uri' => 'test://embedded-resource',
    'mimeType' => 'text/plain', 'text' => 'This is an embedded resource content.']];
foreach ([
    'test_image_content' => [$png],
    'test_audio_content' => [['type' => 'audio', 'mimeType' => 'audio/wav', 'data' => base64_encode($wave)]],
    'test_embedded_resource' => [$embedded],
    'test_multiple_content_types' => [['type' => 'text', 'text' => 'Multiple content types test:'], $png,
        ['type' => 'resource', 'resource' => ['uri' => 'test://mixed-content-resource',
            'mimeType' => 'application/json', 'text' => '{"test":"data","value":123}']]],
] as $name => $content) {
    $registry->addTool($name, 'Return fixed fixture content', ['type' => 'object'], static fn (): ToolResult => new ToolResult($content));
}
$registry->addPrompt(new PromptDefinition('test_prompt_with_image', 'Fixed image prompt', messages: [
    ['role' => 'user', 'content' => $png],
    ['role' => 'user', 'content' => ['type' => 'text', 'text' => 'Please analyze the image above.']],
]));
$registry->addPrompt(new PromptDefinition('test_prompt_with_embedded_resource', 'Fixed resource prompt', arguments: [
    'resourceUri' => ['description' => 'Fixture URI', 'required' => true],
], messages: [
    ['role' => 'user', 'content' => ['type' => 'resource', 'resource' => ['uri' => '{resourceUri}',
        'mimeType' => 'text/plain', 'text' => 'Embedded resource content for testing.']]],
    ['role' => 'user', 'content' => ['type' => 'text', 'text' => 'Please process the embedded resource above.']],
]));
$gateway = getenv('ML_MCP_FIXTURE_GATEWAY') === '1';
(require __DIR__ . '/input-roundtrip-tools.php')($registry);
(require __DIR__ . '/handshake-tools.php')($registry);
if ($gateway) {
    (require __DIR__ . '/gateway-tools.php')($registry);
}
$factory = new Psr17Factory();
$origin = 'http://127.0.0.1:' . $port;
$resource = $origin . '/mcp';
$issuer = $origin . '/issuer';
$validator = new JwtTokenValidator($issuer, $resource, ['fixture' => new Key(hex2bin($key), 'HS512')], ['HS512']);
$oauth = new SdkOAuthResource(new ProtectedResourceMetadata($resource, [$issuer], ['fixture:read']), $validator);
$middleware = new SdkHttpMiddleware($registry, $factory, $factory, oauth: $oauth,
    sessions: $gateway ? null : new SdkHttpSessions(new FileSessionStore($state, 120), new FileSessionLock($state, 1)),
    requestStateKey: hash_hmac('sha256', 'fixture request state', hex2bin($key), true));
$headers = getallheaders();
$request = new ServerRequest($_SERVER['REQUEST_METHOD'], $origin . $_SERVER['REQUEST_URI'],
    $headers, $factory->createStreamFromFile('php://input'));
$response = $middleware->process($request, new readonly class ($factory) implements RequestHandlerInterface {
    public function __construct(private Psr17Factory $factory) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->factory->createResponse(404);
    }
});

$status = $response->getStatusCode();
foreach ($response->getHeaders() as $name => $values) {
    foreach ($values as $value) {
        header("$name: $value", false, $status);
    }
}
http_response_code($status);
$body = $response->getBody();
$streaming = str_starts_with($response->getHeaderLine('Content-Type'), 'text/event-stream');
if ($streaming) {
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
}
while (!$body->eof()) {
    echo $body->read(8192);
    if ($streaming) {
        flush();
    }
    if (connection_aborted()) {
        break;
    }
}
