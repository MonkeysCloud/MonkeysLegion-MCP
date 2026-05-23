<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Middleware\Fixtures;

use Psr\Http\Message\UriInterface;

/**
 * Minimal PSR-7 URI test fixture.
 *
 * @internal Test fixture only.
 */
final class FakeUri implements UriInterface
{
    public function __construct(
        private readonly string $path,
    ) {}

    public function getPath(): string { return $this->path; }
    public function getScheme(): string { return 'http'; }
    public function getAuthority(): string { return 'localhost'; }
    public function getUserInfo(): string { return ''; }
    public function getHost(): string { return 'localhost'; }
    public function getPort(): ?int { return null; }
    public function getQuery(): string { return ''; }
    public function getFragment(): string { return ''; }
    public function withScheme(string $scheme): UriInterface { return clone $this; }
    public function withUserInfo(string $user, ?string $password = null): UriInterface { return clone $this; }
    public function withHost(string $host): UriInterface { return clone $this; }
    public function withPort(?int $port): UriInterface { return clone $this; }
    public function withPath(string $path): UriInterface { return new self($path); }
    public function withQuery(string $query): UriInterface { return clone $this; }
    public function withFragment(string $fragment): UriInterface { return clone $this; }
    public function __toString(): string { return "http://localhost{$this->path}"; }
}
