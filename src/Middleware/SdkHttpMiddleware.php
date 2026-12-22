<?php

declare(strict_types=1);

namespace MonkeysLegion\Mcp\Middleware;

use InvalidArgumentException;
use LogicException;
use Mcp\Server\Authorization\AccessToken;
use Mcp\Server\Transport\Http\Middleware\AuthorizationMiddleware;
use Mcp\Server\Transport\Http\Middleware\ProtectedResourceMetadataMiddleware;
use Mcp\Server\Transport\Http\OAuth\ScopePolicy;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use MonkeysLegion\Mcp\Security\HttpAccessPolicy;
use MonkeysLegion\Mcp\Security\SdkOAuthResource;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Support\JsonResponse;
use MonkeysLegion\Mcp\Transport\SdkHttpSessions;
use MonkeysLegion\Mcp\Transport\SdkRegistryFactory;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/** Opt-in SDK HTTP endpoint for explicitly trusted capabilities. */
final readonly class SdkHttpMiddleware implements MiddlewareInterface
{
    private HttpAccessPolicy $accessPolicy;

    /** @param list<string> $allowedOrigins Exact HTTP(S) origins. No cross-origin preflight is served. */
    public function __construct(
        private McpServer $registry,
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
        #[\SensitiveParameter] ?string $bearerToken = null,
        private array $allowedOrigins = [],
        private string $endpoint = '/mcp',
        private int $maxBodyBytes = 1_048_576,
        private ?SdkOAuthResource $oauth = null,
        private ?SdkHttpSessions $sessions = null,
        private ?LoggerInterface $audit = null,
        #[\SensitiveParameter] private ?string $requestStateKey = null,
    ) {
        if ($requestStateKey !== null && ($oauth === null || strlen($requestStateKey) < 32)) {
            throw new InvalidArgumentException('MCP request state requires OAuth and a signing key of at least 32 bytes.');
        }
        if ($oauth !== null && $bearerToken !== null) {
            throw new InvalidArgumentException('Choose OAuth or the loopback fixture token, not both.');
        }
        if ($sessions !== null && $oauth === null) {
            throw new InvalidArgumentException('Persistent HTTP sessions require OAuth principal binding.');
        }
        if ($oauth !== null && (parse_url($oauth->metadata->getResource(), PHP_URL_PATH) !== $endpoint
            || parse_url($oauth->metadata->getResource(), PHP_URL_QUERY) !== null)) {
            throw new InvalidArgumentException('OAuth resource must match the MCP endpoint path and have no query.');
        }
        $this->accessPolicy = new HttpAccessPolicy($bearerToken, $allowedOrigins);
        if ($maxBodyBytes < 1 || $maxBodyBytes >= PHP_INT_MAX) {
            throw new \InvalidArgumentException('Invalid MCP HTTP body limit.');
        }
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        $metadata = $this->oauth?->metadata;
        $isMetadata = $metadata !== null && $path === $metadata->getMetadataPath() && $request->getMethod() === 'GET';
        if ($path !== $this->endpoint && !$isMetadata) {
            return $handler->handle($request);
        }
        $rejection = $metadata === null ? $this->accessPolicy->rejection($request->getHeaders())
            : $this->accessPolicy->originRejection($request->getHeaders());
        if ($rejection !== null) {
            return $rejection;
        }
        if ($metadata === null) {
            return $this->dispatch($request);
        }

        $host = (string) parse_url($metadata->getResource(), PHP_URL_HOST);
        $edge = $this->hostProtection([$host]);
        return $edge->process($request, self::handler(function (ServerRequestInterface $request) use ($metadata, $isMetadata, $handler): ResponseInterface {
            if ($isMetadata) {
                return (new ProtectedResourceMetadataMiddleware($metadata, $this->responses, $this->streams))->process($request, $handler);
            }
            // Do not invoke the SDK authorization middleware's unauthenticated OPTIONS path.
            if ($request->getMethod() === 'OPTIONS') {
                return $this->methodNotAllowed();
            }
            $scopes = [];
            foreach ($this->registry->tools() as $tool) {
                if ($tool->scopes !== []) {
                    $scopes[$tool->name] = $tool->scopes;
                }
            }
            $authorization = new AuthorizationMiddleware(
                $this->oauth->validator, $metadata, new ScopePolicy(tools: $scopes),
                $this->responses, $this->streams, maxBodyBytes: $this->maxBodyBytes,
            );
            return $authorization->process($request, self::handler($this->authorized(...)));
        }))->withHeader('Cache-Control', 'no-store');
    }

    private function authorized(ServerRequestInterface $request): ResponseInterface
    {
        $token = $request->getAttribute(AccessToken::class);
        if (!$token instanceof AccessToken || !is_string($issuer = $token->getClaim('iss')) || $issuer === ''
            || (($token->getSubject() ?? '') === '' && ($token->getClientId() ?? '') === '')) {
            return new JsonResponse('{"error":"No authenticated principal"}', 401, [
                'WWW-Authenticate' => 'Bearer error="invalid_token", resource_metadata="' . $this->oauth->metadata->getMetadataUrl() . '"',
            ]);
        }
        return $this->dispatch($request, $token);
    }

    private function dispatch(ServerRequestInterface $request, ?AccessToken $token = null): ResponseInterface
    {
        if ($request->getMethod() !== 'POST' && !($this->sessions !== null && $request->getMethod() === 'DELETE')) {
            return $this->methodNotAllowed();
        }
        if (!class_exists(StreamableHttpTransport::class) || !method_exists(StreamableHttpTransport::class, 'setSessionless')) {
            throw new LogicException('Install mcp/sdk ~0.10.0 to use the SDK HTTP middleware.');
        }
        // Never pass the host application's cookies, credentials, or request attributes to capability handlers.
        $protocolRequest = $request->withoutHeader('Authorization')->withoutHeader('Cookie')->withCookieParams([]);
        foreach ($protocolRequest->getAttributes() as $name => $_) {
            $protocolRequest = $protocolRequest->withoutAttribute($name);
        }
        if ($token !== null) {
            $protocolRequest = $protocolRequest->withAttribute(AccessToken::class, $token);
        }
        $transport = new StreamableHttpTransport(
            $protocolRequest,
            responseFactory: $this->responses,
            streamFactory: $this->streams,
            middleware: [$this->hostProtection($this->oauth === null ? ['localhost', '127.0.0.1', '[::1]']
                : [(string) parse_url($this->oauth->metadata->getResource(), PHP_URL_HOST)])],
            maxBodyBytes: $this->maxBodyBytes,
        );
        return (new SdkRegistryFactory())->create(
            $this->registry, $token, $this->sessions, $this->audit,
            allowGatewayTools: $this->sessions !== null || $this->requestStateKey !== null,
            requestStateKey: $this->requestStateKey,
        )->run($transport)->withHeader('Cache-Control', 'no-store');
    }

    private function methodNotAllowed(): ResponseInterface
    {
        return new JsonResponse('{"error":"Method not allowed"}', 405, [
            'Allow' => $this->sessions === null ? 'POST' : 'POST, DELETE', 'Cache-Control' => 'no-store',
        ]);
    }

    private function hostProtection(array $hosts): DnsRebindingProtectionMiddleware
    {
        return new DnsRebindingProtectionMiddleware(allowedHosts: $hosts, allowedOrigins: $this->allowedOrigins,
            responseFactory: $this->responses, streamFactory: $this->streams);
    }

    private static function handler(\Closure $callback): RequestHandlerInterface
    {
        return new readonly class ($callback) implements RequestHandlerInterface {
            public function __construct(private \Closure $callback) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return ($this->callback)($request);
            }
        };
    }
}
