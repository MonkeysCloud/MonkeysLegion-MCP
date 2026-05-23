<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Transport;

use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Transport\StdioTransport;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StdioTransport::class)]
final class StdioTransportTest extends TestCase
{
    public function testStdioProcessesJsonRpc(): void
    {
        $server = new McpServer(new ServerInfo('Test', '1.0.0'));

        // Create in-memory streams
        $input  = fopen('php://memory', 'r+');
        $output = fopen('php://memory', 'r+');

        // Write a ping request
        fwrite($input, json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping', 'params' => []]) . "\n");
        rewind($input);

        $transport = new StdioTransport($input, $output);
        $transport->start($server);

        // Read the output
        rewind($output);
        $response = trim(fgets($output));
        $decoded  = json_decode($response, true);

        $this->assertSame('2.0', $decoded['jsonrpc']);
        $this->assertSame(1, $decoded['id']);
        $this->assertSame([], $decoded['result']);

        fclose($input);
        fclose($output);
    }

    public function testStdioHandlesMultipleRequests(): void
    {
        $server = new McpServer(new ServerInfo('Test', '1.0.0'));
        $server->addTool('echo', 'Echo input', ['type' => 'object', 'properties' => ['msg' => ['type' => 'string']], 'required' => ['msg']], fn($args) => $args['msg']);

        $input  = fopen('php://memory', 'r+');
        $output = fopen('php://memory', 'r+');

        fwrite($input, json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']) . "\n");
        fwrite($input, json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']) . "\n");
        rewind($input);

        $transport = new StdioTransport($input, $output);
        $transport->start($server);

        rewind($output);
        $lines = [];
        while (($line = fgets($output)) !== false) {
            $line = trim($line);
            if ($line !== '') {
                $lines[] = json_decode($line, true);
            }
        }

        $this->assertCount(2, $lines);
        $this->assertSame(1, $lines[0]['id']);
        $this->assertSame(2, $lines[1]['id']);
        $this->assertCount(1, $lines[1]['result']['tools']);

        fclose($input);
        fclose($output);
    }

    public function testStdioSkipsEmptyLines(): void
    {
        $server = new McpServer(new ServerInfo('Test', '1.0.0'));

        $input  = fopen('php://memory', 'r+');
        $output = fopen('php://memory', 'r+');

        fwrite($input, "\n\n");
        fwrite($input, json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']) . "\n");
        fwrite($input, "\n");
        rewind($input);

        $transport = new StdioTransport($input, $output);
        $transport->start($server);

        rewind($output);
        $lines = [];
        while (($line = fgets($output)) !== false) {
            $line = trim($line);
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        $this->assertCount(1, $lines);

        fclose($input);
        fclose($output);
    }
}
