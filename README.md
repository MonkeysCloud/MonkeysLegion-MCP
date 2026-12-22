# MonkeysLegion MCP

[![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-8892BF.svg)](https://php.net)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)

Production-grade **Model Context Protocol** (MCP) server and client for PHP 8.4+.  
MonkeysLegion ships native MCP support — the first PHP framework to do so.

## Features

- **JSON-RPC 2.0 engine** with full batch support
- **Three MCP primitives**: Tools, Resources, and Prompts
- **Attribute-based discovery**: `#[McpTool]`, `#[McpResource]`, `#[McpPrompt]`, `#[McpParam]`
- **Two transports**: Stdio (local AI tools) and Streamable HTTP (remote)
- **PSR-15 Middleware**: Drop-in HTTP integration for any PSR-15 framework
- **DI Provider**: Bootstrap the full MCP stack from MLC configuration
- **MCP Client**: HTTP and Stdio clients for connecting to external MCP servers
- **Schema generation** from PHP method signatures via reflection
- **Schema validation** for tool arguments (types, enums, ranges)
- **Protocol negotiation**: `2024-11-05` and `2025-03-26`
- **Session management** via `MCP-Session-Id` header
- **PSR-3/PSR-7/PSR-15** integration

## Installation

```bash
composer require monkeyscloud/monkeyslegion-mcp
```

### Requirements

- PHP 8.4+
- `psr/log ^3.0`
- `psr/http-message ^2.0`
- `psr/http-server-handler ^1.0`
- `psr/http-server-middleware ^1.0`
- `ext-curl` (for HTTP client transport, optional)

## Experimental official-SDK stdio server

The optional `SdkStdioAdapter` uses `mcp/sdk` for protocol negotiation and stdio framing while reusing a MonkeysLegion `McpServer` registry. Install the SDK in the application with `composer require 'mcp/sdk:~0.10.0'`, then run the adapter from a dedicated local CLI script:

```php
use MonkeysLegion\Mcp\Discovery\AttributeScanner;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Transport\SdkStdioAdapter;

$registry = new McpServer();
// Use a dedicated registry; populate it only with capabilities approved for this local client.
AttributeScanner::scan($registry, [$trustedToolSet]);
(new SdkStdioAdapter())->run($registry);
```

The CLI script must load Composer and construct `$trustedToolSet` before running the adapter. All registered tools, resources, templates and prompts are available to that stdio client. Use only trusted local clients and reserve stdout for MCP frames. The adapter does not transfer custom JSON-RPC handlers, legacy middleware, or the provider's transport settings. Prompt descriptions are advertised in `prompts/list`; the SDK's `prompts/get` handler returns the resolved messages. Existing clients, HTTP endpoints, and transport defaults are unchanged. The adapter's stdio round trips are tested for `2026-07-28`, `2025-11-25`, and `2025-06-18`; this is not independent conformance certification.

## Quick Start

### 1. Create an MCP Server

```php
<?php
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Protocol\ServerInfo;

$server = new McpServer(new ServerInfo('MyApp', '1.0.0'));
```

### 2. Register Tools

```php
$server->addTool(
    name: 'calculate',
    description: 'Perform arithmetic calculations',
    inputSchema: [
        'type'       => 'object',
        'properties' => [
            'operation' => ['type' => 'string', 'enum' => ['add', 'sub', 'mul', 'div']],
            'a'         => ['type' => 'number'],
            'b'         => ['type' => 'number'],
        ],
        'required' => ['operation', 'a', 'b'],
    ],
    handler: function (array $args): float {
        return match ($args['operation']) {
            'add' => $args['a'] + $args['b'],
            'sub' => $args['a'] - $args['b'],
            'mul' => $args['a'] * $args['b'],
            'div' => $args['b'] != 0 ? $args['a'] / $args['b'] : throw new \DivisionByZeroError(),
        };
    },
);
```

### 3. Attribute-Based Registration (Recommended)

```php
<?php
use MonkeysLegion\Mcp\Attributes\McpTool;
use MonkeysLegion\Mcp\Attributes\McpParam;
use MonkeysLegion\Mcp\Attributes\McpResource;
use MonkeysLegion\Mcp\Attributes\McpPrompt;
use MonkeysLegion\Mcp\Prompt\PromptDefinition;

class AppTools
{
    /**
     * Search the database for records matching a query.
     */
    #[McpTool(name: 'search', description: 'Search records')]
    public function search(
        #[McpParam(description: 'Search query string')]
        string $query,
        #[McpParam(description: 'Max results to return', required: false)]
        int $limit = 10,
    ): array {
        // Your search logic here
        return ['results' => [], 'total' => 0];
    }

    #[McpResource(uri: 'app://config', name: 'config', mimeType: 'application/json')]
    public function getConfig(array $params = []): string
    {
        return json_encode(['env' => 'production', 'debug' => false]);
    }

    #[McpPrompt(name: 'code_review', description: 'Review code for best practices')]
    public function codeReview(array $params = []): PromptDefinition
    {
        return new PromptDefinition(
            name: 'code_review',
            description: 'Review code for best practices',
            arguments: [
                'language' => ['description' => 'Programming language', 'required' => true],
            ],
            messages: [
                ['role' => 'system', 'content' => ['type' => 'text', 'text' => 'You are a {language} expert.']],
                ['role' => 'user', 'content' => ['type' => 'text', 'text' => 'Review this code for best practices.']],
            ],
        );
    }
}
```

Scan and register:

```php
use MonkeysLegion\Mcp\Discovery\AttributeScanner;

AttributeScanner::scan($server, [AppTools::class]);
// or scan an entire directory:
AttributeScanner::scanDirectory($server, __DIR__ . '/app/Mcp', 'App\\Mcp');
```

### 4. Choose a Transport

#### Stdio (Local AI Tools — Claude Desktop, etc.)

```php
use MonkeysLegion\Mcp\Transport\StdioTransport;

$transport = new StdioTransport();
$transport->start($server);
```

#### Streamable HTTP (Remote)

Both HTTP integrations deny access by default. Configure a non-empty bearer token from a deployment secret and send it on every request as `Authorization: Bearer <token>`. Missing or invalid credentials receive `401` with `WWW-Authenticate: Bearer`. Use HTTPS for remote access.

Requests that send `Origin` must match an exact origin in the configured allowlist (scheme, host, and port as serialized by the client, without a trailing slash). The default empty list rejects all requests carrying `Origin`. Missing `Origin` is permitted for non-browser clients, but never replaces authentication. An unapproved Origin receives `403` before authentication or MCP dispatch. This check does not configure CORS. Stdio is unchanged.

```php
use MonkeysLegion\Mcp\Security\HttpAccessPolicy;
use MonkeysLegion\Mcp\Transport\StreamableHttpTransport;

$token = getenv('MCP_BEARER_TOKEN');
$accessPolicy = new HttpAccessPolicy(
    bearerToken: $token === false ? null : $token,
    allowedOrigins: ['https://app.example.com'],
);
$transport = new StreamableHttpTransport(accessPolicy: $accessPolicy);
$transport->handleRequest($server);
```

When using the SAPI transport, ensure the web server forwards `Authorization` and `Origin` to PHP.

For framework integration, prefer the PSR-15 middleware. If you call `handlePost()` with an explicit headers array, pass the incoming `Authorization` and `Origin` headers along with the MCP headers. Return the response carried by `HttpAccessDeniedException` if thrown. `McpServer::handleJson()` is a protocol API, not an HTTP entry point.

#### PSR-15 Middleware (Recommended for Frameworks)

```php
use MonkeysLegion\Mcp\Middleware\McpMiddleware;

// Mount on your middleware stack — handles POST, GET, DELETE on /mcp
$middleware = new McpMiddleware($server, '/mcp', $accessPolicy);

// Or use the Provider with the same HTTP settings:
use MonkeysLegion\Mcp\Provider\McpProvider;

$mcpConfig = $config['mcp'] ?? [];
$mcpConfig['http']['bearer_token'] = $token === false ? null : $token;
$provider   = new McpProvider($mcpConfig);
$middleware = $provider->middleware();  // Auto-wired with server + discovery
$server     = $provider->server();     // Singleton, pre-scanned
$transport  = $provider->transport();  // stdio or http based on config
```

Authenticated HTTP POST bodies are limited to 1 MiB by default. Set `http.max_request_bytes` to a positive integer to adjust the limit; oversized input receives HTTP `413` before JSON-RPC dispatch. Configure request size and time limits at your web server or proxy as well, because it may buffer the body before PHP sees it. Stdio is unaffected.

#### Experimental SDK-backed HTTP (loopback fixture)

Install `mcp/sdk ~0.10.0`, then construct `SdkHttpMiddleware` with your explicitly trusted registry, PSR-17 response and stream factories, and a deployment-provided bearer token. Mount it instead of the legacy `McpMiddleware` on the chosen path. Without a token, the middleware denies access. The SDK's default loopback Host allowlist remains enforced; use this adapter on a loopback-bound fixture only. The default body limit is 1 MiB (`maxBodyBytes`).

The fixture-token mode supports sessionless POST only. Use OAuth mode for a deployed resource server; never reuse the fixture credential or signing key.

#### OAuth resource server, tool scopes, and session-bound SSE

Install `mcp/sdk ~0.10.0` and, for JWT validation, `firebase/php-jwt ^7.0`. Supply the existing authorization server’s exact issuer and the public MCP endpoint as the expected token audience. The application supplies trusted signing keys, or configures the SDK's `JwtTokenValidator::fromIssuer()` with a PSR-6 cache and a bounded HTTP client. This middleware does not issue tokens or run an authorization server.

```php
$metadata = new \Mcp\Server\Transport\Http\OAuth\ProtectedResourceMetadata(
    'https://mcp.example.com/mcp', ['https://login.example.com'], ['invoices:read'],
);
$validator = new \Mcp\Server\Transport\Http\OAuth\JwtTokenValidator(
    'https://login.example.com', $metadata->getResource(), $trustedVerificationKeys,
    algorithms: ['RS256'], tokenType: 'at+jwt',
);
$middleware = new \MonkeysLegion\Mcp\Middleware\SdkHttpMiddleware(
    $registry, $responseFactory, $streamFactory,
    oauth: new \MonkeysLegion\Mcp\Security\SdkOAuthResource($metadata, $validator),
    audit: $logger,
);
```

Register `#[McpTool(scopes: ['invoices:read'])]` or use the `scopes:` argument to `addTool()`. All listed scopes are required, and class-level requirements are inherited. Unauthorized tools are hidden from discovery and denied before execution; stdio and the legacy server cannot execute scoped tools. The resource metadata route is public, and OAuth challenges identify it. The optional logger records executed calls with a tool name, principal and argument digests, and outcome; it never includes bearer tokens or raw tool arguments. Restrict access to these logs: a digest of predictable input is not anonymization.

Optionally pass `sessions: new SdkHttpSessions($store, $lock)` with a shared SDK session store and its matching lock. Keep file state outside the web root with restricted permissions; use shared state and locking for multiple replicas. Older clients can initialize, continue with `Mcp-Session-Id`, receive SSE progress during a POST, and terminate with DELETE. Tokens are validated on every request, and the SDK binds sessions to the issuer, subject and client. The `2026-07-28` revision remains stateless. A progress-enabled tool registered with `reportsProgress: true` receives a second callback argument `(float $progress, ?float $total = null, ?string $message = null)`. The HTTP runtime must stream the SDK response body without buffering or stringifying it before headers are sent. Standalone GET event streams, replay/resume, and browser preflights are not provided.

Use HTTPS, enforce the canonical resource host at the ingress, and configure body, request-time and rate limits there. Do not attach app credentials to tool calls. Keep the endpoint registry explicitly trusted.

With Composer dev dependencies, Node.js 22+, npm and curl installed, run `bash tests/Interop/http-conformance.sh` to exercise the fixture with the official MCP conformance CLI `0.2.0`. It binds only to `127.0.0.1`, generates a short-lived signed JWT and temporary session store, and runs targeted scenarios across the three revisions: tool discovery and calls, typed tool errors, resource and template reads, and prompt discovery and retrieval. It also checks initialize and ping on the older revisions and missing-resource behavior on `2026-07-28`. Set `ML_MCP_FIXTURE_PORT` if port 18479 is in use. The harness removes the disposable server and results on exit. It also exercises authenticated session creation/deletion and streamed tool progress on the older revisions. It does not run the full conformance suite, perform a real authorization-server login, or attest production readiness.

### 5. Resources & Templates

```php
use MonkeysLegion\Mcp\Resource\ResourceTemplate;

// Static resource
$server->addResource(
    name: 'readme',
    uri: 'file:///README.md',
    content: file_get_contents('README.md'),
    mimeType: 'text/markdown',
);

// Dynamic resource template
$server->addResourceTemplate(
    new ResourceTemplate('db://users/{id}', 'user', 'application/json', 'Fetch a user'),
    fn(array $params) => json_encode(User::find($params['id'])),
);
```

## MCP Client

### HTTP Client

```php
use MonkeysLegion\Mcp\Client\McpClient;
use MonkeysLegion\Mcp\Client\ClientConfig;

$client = new McpClient(new ClientConfig(
    serverUrl: 'https://example.com/mcp',
    timeout: 30,
    headers: ['Authorization' => 'Bearer ' . $token], // Token from your deployment secret
));

// Initialize session
$client->initialize();

// List and call tools
$tools  = $client->listTools();
$result = $client->callTool('search', ['query' => 'PHP 8.4']);

// Resources and Prompts
$resources = $client->listResources();
$content   = $client->readResource('file:///README.md');
$prompts   = $client->listPrompts();
$prompt    = $client->getPrompt('code_review', ['language' => 'PHP']);
```

### Stdio Client (Subprocess)

```php
use MonkeysLegion\Mcp\Client\StdioClient;

$client = new StdioClient('php mcp-server.php');
$client->start();
$client->initialize();

$tools  = $client->listTools();
$result = $client->callTool('calculate', ['operation' => 'add', 'a' => 3, 'b' => 5]);

$client->stop();
```

## MLC Configuration

```yaml
# config/mcp.mlc

mcp:
  server:
    name: "MyApp-MCP"
    version: "1.0.0"

  transport: "stdio"           # stdio | streamable-http
  endpoint: "/mcp"             # HTTP endpoint (streamable-http only)
  protocol_version: "2025-03-26"

  http:
    # Set bearer_token from a deployment secret in the provider config.
    allowed_origins: []
    max_request_bytes: 1048576

  scan:
    directories:
      - path: "app/Mcp"
        namespace: "App\\Mcp"

  logging:
    enabled: true
    level: "debug"
```

## Claude Desktop Integration

Add to your Claude Desktop config (`claude_desktop_config.json`):

```json
{
  "mcpServers": {
    "my-app": {
      "command": "php",
      "args": ["/path/to/your/mcp-server.php"]
    }
  }
}
```

Create `mcp-server.php`:

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Discovery\AttributeScanner;
use MonkeysLegion\Mcp\Transport\StdioTransport;

$server = new McpServer(new ServerInfo('MyApp', '1.0.0'));

// Register your tools
AttributeScanner::scanDirectory($server, __DIR__ . '/app/Mcp', 'App\\Mcp');

// Start stdio transport
(new StdioTransport())->start($server);
```

## Protocol Support

| Feature | 2024-11-05 | 2025-03-26 |
|---------|:----------:|:----------:|
| Tools | ✅ | ✅ |
| Resources | ✅ | ✅ |
| Prompts | ❌ | ✅ |
| Streamable HTTP | ❌ | ✅ |
| Session management | ❌ | ✅ |
| Stdio transport | ✅ | ✅ |

## Testing

```bash
composer test
```

The suite covers:

- JSON-RPC 2.0 engine (messages, responses, errors)
- All MCP handlers (initialize, ping, tools, resources, prompts)
- Schema generation and validation
- Attribute scanning and discovery
- HTTP authorization and Origin checks, including PSR-15 middleware routing
- DI provider (factories, singletons, config, discovery)
- Stdio transport with in-memory streams
- Full server integration

## License

MIT — see [LICENSE](LICENSE).
