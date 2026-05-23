<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Protocol\JsonRpc;

use MonkeysLegion\Mcp\Protocol\JsonRpc\Message;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Message::class)]
final class MessageTest extends TestCase
{
    public function testFromArrayWithAllFields(): void
    {
        $msg = Message::fromArray([
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'tools/list',
            'params'  => ['cursor' => 'abc'],
        ]);

        $this->assertSame('tools/list', $msg->method);
        $this->assertSame(1, $msg->id);
        $this->assertSame(['cursor' => 'abc'], $msg->params);
        $this->assertTrue($msg->isRequest);
        $this->assertFalse($msg->isNotification);
    }

    public function testFromArrayNotification(): void
    {
        $msg = Message::fromArray([
            'method' => 'notifications/initialized',
        ]);

        $this->assertSame('notifications/initialized', $msg->method);
        $this->assertNull($msg->id);
        $this->assertTrue($msg->isNotification);
        $this->assertFalse($msg->isRequest);
    }

    public function testFromArrayDefaultsEmptyParams(): void
    {
        $msg = Message::fromArray(['method' => 'ping']);
        $this->assertSame([], $msg->params);
    }

    public function testFromArrayNonArrayParamsDefaultsToEmpty(): void
    {
        $msg = Message::fromArray(['method' => 'ping', 'params' => 'invalid']);
        $this->assertSame([], $msg->params);
    }

    public function testFromArrayWithStringId(): void
    {
        $msg = Message::fromArray([
            'method' => 'tools/call',
            'id'     => 'abc-123',
        ]);
        $this->assertSame('abc-123', $msg->id);
    }

    public function testFromArrayThrowsOnMissingMethod(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Message::fromArray(['id' => 1]);
    }

    public function testFromArrayThrowsOnNonStringMethod(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Message::fromArray(['method' => 123]);
    }

    public function testFromJsonSingleMessage(): void
    {
        $json = '{"jsonrpc":"2.0","id":1,"method":"ping","params":{}}';
        $msg  = Message::fromJson($json);

        $this->assertInstanceOf(Message::class, $msg);
        $this->assertSame('ping', $msg->method);
    }

    public function testFromJsonBatchMessages(): void
    {
        $json = '[
            {"jsonrpc":"2.0","id":1,"method":"ping"},
            {"jsonrpc":"2.0","id":2,"method":"tools/list"}
        ]';
        $messages = Message::fromJson($json);

        $this->assertIsArray($messages);
        $this->assertCount(2, $messages);
        $this->assertSame('ping', $messages[0]->method);
        $this->assertSame('tools/list', $messages[1]->method);
    }

    public function testFromJsonThrowsOnMalformedJson(): void
    {
        $this->expectException(\JsonException::class);
        Message::fromJson('{invalid json}');
    }

    public function testFromJsonThrowsOnInvalidMessage(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Message::fromJson('{"id":1}');
    }

    public function testReadonlyProperties(): void
    {
        $msg = new Message('test', ['a' => 1], 42);
        $this->assertSame('test', $msg->method);
        $this->assertSame(['a' => 1], $msg->params);
        $this->assertSame(42, $msg->id);
    }
}
