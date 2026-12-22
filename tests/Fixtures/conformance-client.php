<?php
declare(strict_types=1);

use MonkeysLegion\Mcp\Client\ClientConfig;
use MonkeysLegion\Mcp\Client\McpClient;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$url = $argv[1] ?? '';
$parts = parse_url($url);
$version = getenv('MCP_CONFORMANCE_PROTOCOL_VERSION');
if (($parts['scheme'] ?? null) !== 'http' || !in_array($parts['host'] ?? null, ['127.0.0.1', 'localhost', '[::1]'], true)
    || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || !isset($parts['port']) || ($parts['path'] ?? '') !== '/mcp'
    || getenv('MCP_CONFORMANCE_SCENARIO') !== 'tools_call' || !is_string($version)) {
    fwrite(STDERR, "Expected the official loopback tools_call scenario.\n");
    exit(2);
}

try {
    $client = new McpClient(new ClientConfig($url, timeout: 4, connectTimeout: 2, requestedVersion: $version));
    $client->initialize();
    if (!in_array('add_numbers', array_column($client->listTools(), 'name'), true)) {
        throw new RuntimeException('The expected tool was not listed.');
    }
    $result = $client->callTool('add_numbers', ['a' => 2, 'b' => 3]);
    if (($result['isError'] ?? false) || ($result['content'][0]['text'] ?? '') !== 'The sum of 2 and 3 is 5') {
        throw new RuntimeException('Unexpected tool result.');
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
