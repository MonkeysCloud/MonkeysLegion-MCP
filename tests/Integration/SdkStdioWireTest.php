<?php

declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Wire fixtures deliberately use no official SDK client or SDK schema classes. */
final class SdkStdioWireTest extends TestCase
{
    public static function revisions(): iterable
    {
        yield ['2026-07-28'];
        yield ['2025-11-25'];
        yield ['2025-06-18'];
    }

    #[DataProvider('revisions')]
    public function testJsonRpcOverStdio(string $revision): void
    {
        $child = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/sdk-stdio-server.php'], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR,
        ], $pipes);
        self::assertIsResource($child);
        [$input, $output] = $pipes;

        try {
            stream_set_timeout($output, 5);
            $clientInfo = ['name' => 'ml-wire-test', 'version' => '1.0.0'];
            $meta = [];
            if ($revision === '2026-07-28') {
                $meta = ['_meta' => [
                    'io.modelcontextprotocol/protocolVersion' => $revision,
                    'io.modelcontextprotocol/clientInfo' => $clientInfo,
                    'io.modelcontextprotocol/clientCapabilities' => new \stdClass(),
                ]];
                $discovery = self::request($input, $output, 1, 'server/discover', $meta);
                self::assertContains($revision, $discovery['supportedVersions']);
                self::assertSame('complete', $discovery['resultType'] ?? null);
                self::assertSame('ml-stdio-fixture', $discovery['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? null);
            } else {
                $initialized = self::request($input, $output, 1, 'initialize', [
                    'protocolVersion' => $revision,
                    'capabilities' => new \stdClass(),
                    'clientInfo' => $clientInfo,
                ]);
                self::assertSame($revision, $initialized['protocolVersion']);
                self::assertSame('ml-stdio-fixture', $initialized['serverInfo']['name']);
                self::send($input, ['method' => 'notifications/initialized']);
            }

            $tools = self::request($input, $output, 2, 'tools/list', $meta)['tools'];
            $byName = array_column($tools, null, 'name');
            self::assertCount(2, $byName);
            self::assertSame(['name'], $byName['greet']['inputSchema']['required']);

            $result = self::request($input, $output, 3, 'tools/call', $meta + [
                'name' => 'greet', 'arguments' => ['name' => 'Ada'],
            ]);
            self::assertFalse($result['isError'] ?? false);
            self::assertSame([['type' => 'text', 'text' => 'welcome, Ada']], $result['content']);
        } finally {
            fclose($input);
            fclose($output);
            // The fixture has no persistent work; bound cleanup even on a failed assertion.
            proc_terminate($child, 9);
            proc_close($child);
        }
    }

    private static function request($input, $output, int $id, string $method, array $params): array
    {
        self::send($input, ['id' => $id, 'method' => $method, 'params' => (object) $params]);
        $frame = fgets($output, 65_536);
        self::assertIsString($frame, "No response for $method (timeout or EOF).");
        self::assertStringEndsWith("\n", $frame, "Missing frame delimiter for $method.");
        $message = json_decode($frame, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($message);
        self::assertSame('2.0', $message['jsonrpc']);
        self::assertSame($id, $message['id']);
        self::assertArrayNotHasKey('error', $message, $frame);
        self::assertIsArray($message['result']);
        return $message['result'];
    }

    private static function send($input, array $message): void
    {
        $frame = json_encode(['jsonrpc' => '2.0'] + $message, JSON_THROW_ON_ERROR) . "\n";
        self::assertSame(strlen($frame), fwrite($input, $frame));
        self::assertTrue(fflush($input));
    }
}
