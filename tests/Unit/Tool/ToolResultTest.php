<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Tool;

use MonkeysLegion\Mcp\Tool\ToolResult;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ToolResult::class)]
final class ToolResultTest extends TestCase
{
    public function testTextFactory(): void
    {
        $result = ToolResult::text('hello');
        $this->assertFalse($result->isError);
        $this->assertCount(1, $result->content);
        $this->assertSame('text', $result->content[0]['type']);
        $this->assertSame('hello', $result->content[0]['text']);
    }

    public function testJsonFactory(): void
    {
        $result = ToolResult::json(['key' => 'value']);
        $this->assertFalse($result->isError);
        $this->assertSame('{"key":"value"}', $result->content[0]['text']);
    }

    public function testErrorFactory(): void
    {
        $result = ToolResult::error('something failed');
        $this->assertTrue($result->isError);
        $this->assertSame('something failed', $result->content[0]['text']);
    }

    public function testImageFactory(): void
    {
        $result = ToolResult::image('base64data', 'image/jpeg');
        $this->assertFalse($result->isError);
        $this->assertSame('image', $result->content[0]['type']);
        $this->assertSame('base64data', $result->content[0]['data']);
        $this->assertSame('image/jpeg', $result->content[0]['mimeType']);
    }

    public function testImageFactoryDefaultMimeType(): void
    {
        $result = ToolResult::image('data');
        $this->assertSame('image/png', $result->content[0]['mimeType']);
    }

    public function testToArray(): void
    {
        $result = ToolResult::text('ok');
        $array  = $result->toArray();

        $this->assertArrayHasKey('content', $array);
        $this->assertArrayHasKey('isError', $array);
        $this->assertFalse($array['isError']);
        $this->assertCount(1, $array['content']);
    }

    public function testCustomContentBlocks(): void
    {
        $result = new ToolResult(
            content: [
                ['type' => 'text', 'text' => 'first'],
                ['type' => 'text', 'text' => 'second'],
            ],
        );
        $this->assertCount(2, $result->content);
    }
}
