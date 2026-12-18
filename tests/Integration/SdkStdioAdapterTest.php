<?php

declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Integration;

use Mcp\Client\Client;
use Mcp\Client\Transport\StdioTransport;
use Mcp\Schema\Enum\ProtocolVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SdkStdioAdapterTest extends TestCase
{
    public static function revisions(): iterable
    {
        yield 'current' => [ProtocolVersion::V2026_07_28];
        yield '2025-11-25' => [ProtocolVersion::V2025_11_25];
        yield '2025-06-18' => [ProtocolVersion::V2025_06_18];
    }

    #[DataProvider('revisions')]
    public function testAttributeRegistryOverNativeStdio(ProtocolVersion $version): void
    {
        $client = Client::builder()->setProtocolVersion($version)->setFallbackProtocolVersion(null)
            ->setInitTimeout(5)->setRequestTimeout(5)->build();
        try {
            $client->connect(new StdioTransport(PHP_BINARY, [dirname(__DIR__) . '/Fixtures/sdk-stdio-server.php']));
            self::assertSame($version, $client->getProtocolVersion());
            self::assertSame('ml-stdio-fixture', $client->getServerInfo()?->name);
            $tools = [];
            foreach ($client->listTools()->tools as $tool) {
                $tools[$tool->name] = $tool;
            }
            self::assertCount(2, $tools);
            self::assertSame(['name'], $tools['greet']->inputSchema['required']);
            self::assertSame('Caller name', $tools['greet']->inputSchema['properties']['name']['description']);
            $reply = $client->callTool('greet', ['name' => 'Ada']);
            self::assertFalse($reply->isError);
            self::assertSame('welcome, Ada', $reply->content[0]->text);
            $error = $client->callTool('failure');
            self::assertTrue($error->isError);
            self::assertSame('fixture error', $error->content[0]->text);
            self::assertSame('static_fixture', $client->listResources()->resources[0]->name);
            self::assertSame('welcome', $client->readResource('fixture://static')->contents[0]->text);
            self::assertSame('items', $client->listResourceTemplates()->resourceTemplates[0]->name);
            self::assertSame('{"id":"42"}', $client->readResource('fixture://items/42')->contents[0]->text);
            self::assertSame('name', $client->listPrompts()->prompts[0]->arguments[0]->name);
            self::assertSame('Introduce Ada', $client->getPrompt('introduction', ['name' => 'Ada'])->messages[0]->content->text);
        } finally {
            $client->disconnect();
        }
    }
}
