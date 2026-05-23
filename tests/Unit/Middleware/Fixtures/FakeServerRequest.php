<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Middleware\Fixtures;

use MonkeysLegion\Mcp\Support\StringStream;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;

/**
 * Minimal PSR-7 ServerRequest for testing the McpMiddleware.
 *
 * @internal Test fixture only.
 */
final class FakeServerRequest implements ServerRequestInterface
{
    /** @var array<string, list<string>> */
    private array $headers = [];

    /** @var array<string, mixed> */
    private array $attributes = [];

    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly string $body = '',
        array $headers = [],
    ) {
        foreach ($headers as $name => $value) {
            $this->headers[strtolower($name)] = is_array($value) ? $value : [$value];
        }
    }

    public function getMethod(): string { return $this->method; }
    public function getUri(): UriInterface { return new FakeUri($this->path); }
    public function getBody(): StreamInterface { return new StringStream($this->body); }

    public function getHeaderLine(string $name): string
    {
        $values = $this->headers[strtolower($name)] ?? [];
        return implode(', ', $values);
    }

    public function getHeader(string $name): array { return $this->headers[strtolower($name)] ?? []; }
    public function hasHeader(string $name): bool { return isset($this->headers[strtolower($name)]); }
    public function getHeaders(): array { return $this->headers; }

    // Attribute methods
    public function getAttribute(string $name, $default = null): mixed { return $this->attributes[$name] ?? $default; }
    public function getAttributes(): array { return $this->attributes; }
    public function withAttribute(string $name, $value): ServerRequestInterface { $c = clone $this; $c->attributes[$name] = $value; return $c; }
    public function withoutAttribute(string $name): ServerRequestInterface { $c = clone $this; unset($c->attributes[$name]); return $c; }

    // Stubs for interface compliance
    public function getRequestTarget(): string { return $this->path; }
    public function withRequestTarget(string $requestTarget): static { return clone $this; }
    public function withMethod(string $method): static { return clone $this; }
    public function withUri(UriInterface $uri, bool $preserveHost = false): static { return clone $this; }
    public function getProtocolVersion(): string { return '1.1'; }
    public function withProtocolVersion(string $version): static { return clone $this; }
    public function withHeader(string $name, $value): static { $c = clone $this; $c->headers[strtolower($name)] = is_array($value) ? $value : [$value]; return $c; }
    public function withAddedHeader(string $name, $value): static { return clone $this; }
    public function withoutHeader(string $name): static { return clone $this; }
    public function withBody(StreamInterface $body): static { return clone $this; }
    public function getServerParams(): array { return []; }
    public function getCookieParams(): array { return []; }
    public function withCookieParams(array $cookies): static { return clone $this; }
    public function getQueryParams(): array { return []; }
    public function withQueryParams(array $query): static { return clone $this; }
    public function getUploadedFiles(): array { return []; }
    public function withUploadedFiles(array $uploadedFiles): static { return clone $this; }
    public function getParsedBody(): mixed { return null; }
    public function withParsedBody($data): static { return clone $this; }
}
