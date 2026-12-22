<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Security;

use InvalidArgumentException;
use MonkeysLegion\Mcp\Security\HttpAccessPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HttpAccessPolicy::class)]
final class HttpAccessPolicyTest extends TestCase
{
    #[DataProvider('requestHeaders')]
    public function testAccessRequiresValidCredentialsAndAnAllowedOriginWhenPresent(array $headers, ?int $status): void
    {
        $policy = new HttpAccessPolicy('test-token', ['https://app.example:8443']);
        $this->assertSame($status, $policy->rejection($headers)?->getStatusCode());
    }

    public static function requestHeaders(): iterable
    {
        $valid = ['authorization' => 'bearer test-token'];
        yield 'non-browser client' => [$valid, null];
        yield 'allowed browser origin' => [$valid + ['origin' => ['https://app.example:8443']], null];
        yield 'allowed origin does not authenticate' => [['Origin' => 'https://app.example:8443'], 401];
        yield 'incorrect credential' => [['Authorization' => 'Bearer other-token'], 401];
        yield 'unsupported scheme' => [['Authorization' => 'Basic test-token'], 401];
        yield 'missing credential value' => [['Authorization' => 'Bearer'], 401];
        yield 'multiple credentials' => [['Authorization' => ['Bearer test-token', 'Bearer test-token']], 401];
        yield 'unlisted origin' => [$valid + ['Origin' => 'https://other.example:8443'], 403];
        yield 'different scheme' => [$valid + ['Origin' => 'http://app.example:8443'], 403];
        yield 'different port' => [$valid + ['Origin' => 'https://app.example'], 403];
        yield 'multiple origins' => [$valid + ['Origin' => ['https://app.example:8443', 'https://other.example']], 403];
        yield 'empty origin' => [$valid + ['Origin' => ''], 403];
        yield 'opaque origin' => [$valid + ['Origin' => 'null'], 403];
    }

    #[DataProvider('invalidOrigins')]
    public function testAllowlistMustContainExplicitOrigins(string $origin): void
    {
        $this->expectException(InvalidArgumentException::class);
        new HttpAccessPolicy('test-token', [$origin]);
    }

    public static function invalidOrigins(): iterable
    {
        yield ['*'];
        yield ['null'];
        yield ['https://app.example/path'];
        yield ['https://app.example:65536'];
    }

    public function testEmptyTokenIsInvalidConfiguration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new HttpAccessPolicy('');
    }
}
