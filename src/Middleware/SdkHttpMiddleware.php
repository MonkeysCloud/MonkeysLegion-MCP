<?php

declare(strict_types=1);

namespace MonkeysLegion\Mcp\Middleware;

use LogicException;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use MonkeysLegion\Mcp\Security\HttpAccessPolicy;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Support\JsonResponse;
use MonkeysLegion\Mcp\Transport\SdkRegistryFactory;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Opt-in, sessionless SDK HTTP endpoint for explicitly trusted capabilities. */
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
    ) {
        $this->accessPolicy = new HttpAccessPolicy($bearerToken, $allowedOrigins);
        if ($maxBodyBytes < 1 || $maxBodyBytes >= PHP_INT_MAX) {
            throw new \InvalidArgumentException('Invalid MCP HTTP body limit.');
        }
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getUri()->getPath() !== $this->endpoint) {
            return $handler->handle($request);
        }
        if (($rejection = $this->accessPolicy->rejection($request->getHeaders())) !== null) {
            return $rejection;
        }
        if ($request->getMethod() !== 'POST') {
            return new JsonResponse('{"error":"Method not allowed"}', 405, ['Allow' => 'POST', 'Cache-Control' => 'no-store']);
        }
        if (!class_exists(StreamableHttpTransport::class) || !method_exists(StreamableHttpTransport::class, 'setSessionless')) {
            throw new LogicException('Install mcp/sdk ~0.10.0 to use the SDK HTTP middleware.');
        }
        // Never pass the host application's cookies, credentials, or request attributes to capability handlers.
        $protocolRequest = $request->withoutHeader('Authorization')->withoutHeader('Cookie')->withCookieParams([]);
        foreach ($protocolRequest->getAttributes() as $name => $_) {
            $protocolRequest = $protocolRequest->withoutAttribute($name);
        }
        $transport = new StreamableHttpTransport(
            $protocolRequest,
            responseFactory: $this->responses,
            streamFactory: $this->streams,
            middleware: [new DnsRebindingProtectionMiddleware(
                allowedOrigins: $this->allowedOrigins,
                responseFactory: $this->responses,
                streamFactory: $this->streams,
            )],
            maxBodyBytes: $this->maxBodyBytes,
        );
        return (new SdkRegistryFactory())->create($this->registry)->run($transport)->withHeader('Cache-Control', 'no-store');
    }
}
