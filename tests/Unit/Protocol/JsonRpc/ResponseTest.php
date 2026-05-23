<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Protocol\JsonRpc;

use MonkeysLegion\Mcp\Protocol\JsonRpc\ErrorCode;
use MonkeysLegion\Mcp\Protocol\JsonRpc\Response;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Response::class)]
final class ResponseTest extends TestCase
{
    public function testSuccessResponse(): void
    {
        $response = Response::success(1, ['key' => 'value']);
        $array    = $response->toArray();

        $this->assertSame('2.0', $array['jsonrpc']);
        $this->assertSame(1, $array['id']);
        $this->assertSame(['key' => 'value'], $array['result']);
        $this->assertArrayNotHasKey('error', $array);
    }

    public function testSuccessResponseWithNullId(): void
    {
        $response = Response::success(null, ['data' => true]);
        $this->assertNull($response->id);
        $this->assertSame(['data' => true], $response->result);
    }

    public function testSuccessResponseWithStringId(): void
    {
        $response = Response::success('abc-123', ['ok' => true]);
        $this->assertSame('abc-123', $response->id);
    }

    public function testErrorResponse(): void
    {
        $response = Response::error(2, -32600, 'Invalid request');
        $array    = $response->toArray();

        $this->assertSame('2.0', $array['jsonrpc']);
        $this->assertSame(2, $array['id']);
        $this->assertSame(-32600, $array['error']['code']);
        $this->assertSame('Invalid request', $array['error']['message']);
        $this->assertArrayNotHasKey('data', $array['error']);
    }

    public function testErrorResponseWithData(): void
    {
        $response = Response::error(3, -32603, 'Internal error', ['details' => 'stack trace']);
        $array    = $response->toArray();

        $this->assertSame(['details' => 'stack trace'], $array['error']['data']);
    }

    public function testParseError(): void
    {
        $response = Response::parseError();
        $array    = $response->toArray();

        $this->assertNull($array['id']);
        $this->assertSame(ErrorCode::ParseError->value, $array['error']['code']);
        $this->assertSame('Parse error', $array['error']['message']);
    }

    public function testParseErrorWithCustomMessage(): void
    {
        $response = Response::parseError('Unexpected token');
        $this->assertSame('Unexpected token', $response->error['message']);
    }

    public function testMethodNotFound(): void
    {
        $response = Response::methodNotFound(5, 'foo/bar');
        $array    = $response->toArray();

        $this->assertSame(5, $array['id']);
        $this->assertSame(ErrorCode::MethodNotFound->value, $array['error']['code']);
        $this->assertStringContainsString('foo/bar', $array['error']['message']);
    }

    public function testInvalidParams(): void
    {
        $response = Response::invalidParams(6, 'missing field: name');
        $array    = $response->toArray();

        $this->assertSame(ErrorCode::InvalidParams->value, $array['error']['code']);
        $this->assertStringContainsString('missing field: name', $array['error']['message']);
    }

    public function testInternalError(): void
    {
        $response = Response::internalError(7, 'Something went wrong');
        $array    = $response->toArray();

        $this->assertSame(ErrorCode::InternalError->value, $array['error']['code']);
    }

    public function testSuccessWithEmptyResult(): void
    {
        $response = Response::success(8, []);
        $array    = $response->toArray();

        $this->assertSame([], $array['result']);
    }

    public function testResponseIsReadonly(): void
    {
        $response = Response::success(1, ['x' => 1]);
        $this->assertSame(1, $response->id);
        $this->assertSame(['x' => 1], $response->result);
        $this->assertNull($response->error);
    }
}
