<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Security;

use MonkeysLegion\Mcp\Security\HttpRequestBodyLimit;
use MonkeysLegion\Mcp\Support\JsonResponse;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;

final class HttpRequestBodyLimitTest extends TestCase
{
    public function testUnknownSizeIsReadOnlyUpToLimitPlusOne(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getSize')->willReturn(null);
        $stream->method('eof')->willReturn(false);
        $stream->expects(self::once())->method('read')->with(5)->willReturn('abcde');
        $result = (new HttpRequestBodyLimit(4))->fromStream($stream);
        self::assertInstanceOf(JsonResponse::class, $result);
        self::assertSame(413, $result->getStatusCode());
    }

    public function testKnownOversizeBodyIsNotRead(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getSize')->willReturn(5);
        $stream->expects(self::never())->method('read');
        $result = (new HttpRequestBodyLimit(4))->fromStream($stream);
        self::assertInstanceOf(JsonResponse::class, $result);
        self::assertSame(413, $result->getStatusCode());
    }

    public function testNonProgressingStreamIsRejected(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('eof')->willReturn(false);
        $stream->expects(self::once())->method('read')->willReturn('');
        $result = (new HttpRequestBodyLimit(4))->fromStream($stream);
        self::assertInstanceOf(JsonResponse::class, $result);
        self::assertSame(400, $result->getStatusCode());
    }
}
