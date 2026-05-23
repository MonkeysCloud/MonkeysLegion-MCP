<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Protocol\JsonRpc;

use MonkeysLegion\Mcp\Protocol\JsonRpc\ErrorCode;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ErrorCode::class)]
final class ErrorCodeTest extends TestCase
{
    public function testParseErrorValue(): void
    {
        $this->assertSame(-32700, ErrorCode::ParseError->value);
    }

    public function testInvalidRequestValue(): void
    {
        $this->assertSame(-32600, ErrorCode::InvalidRequest->value);
    }

    public function testMethodNotFoundValue(): void
    {
        $this->assertSame(-32601, ErrorCode::MethodNotFound->value);
    }

    public function testInvalidParamsValue(): void
    {
        $this->assertSame(-32602, ErrorCode::InvalidParams->value);
    }

    public function testInternalErrorValue(): void
    {
        $this->assertSame(-32603, ErrorCode::InternalError->value);
    }

    #[DataProvider('labelProvider')]
    public function testLabel(ErrorCode $code, string $expectedLabel): void
    {
        $this->assertSame($expectedLabel, $code->label());
    }

    /**
     * @return iterable<string, array{ErrorCode, string}>
     */
    public static function labelProvider(): iterable
    {
        yield 'parse error'      => [ErrorCode::ParseError, 'Parse error'];
        yield 'invalid request'  => [ErrorCode::InvalidRequest, 'Invalid request'];
        yield 'method not found' => [ErrorCode::MethodNotFound, 'Method not found'];
        yield 'invalid params'   => [ErrorCode::InvalidParams, 'Invalid params'];
        yield 'internal error'   => [ErrorCode::InternalError, 'Internal error'];
    }

    public function testTryFromValidValue(): void
    {
        $this->assertSame(ErrorCode::ParseError, ErrorCode::tryFrom(-32700));
    }

    public function testTryFromInvalidValue(): void
    {
        $this->assertNull(ErrorCode::tryFrom(-99999));
    }

    public function testCasesCount(): void
    {
        $this->assertCount(5, ErrorCode::cases());
    }
}
