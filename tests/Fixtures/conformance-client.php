<?php
declare(strict_types=1);

use MonkeysLegion\Mcp\Client\ClientConfig;
use MonkeysLegion\Mcp\Client\McpClient;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$url = $argv[1] ?? '';
$parts = parse_url($url);
$version = getenv('MCP_CONFORMANCE_PROTOCOL_VERSION');
$scenario = getenv('MCP_CONFORMANCE_SCENARIO');
if (($parts['scheme'] ?? null) !== 'http' || !in_array($parts['host'] ?? null, ['127.0.0.1', 'localhost', '[::1]'], true)
    || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || !isset($parts['port']) || ($parts['path'] ?? '') !== '/mcp'
    || !in_array($scenario, ['tools_call', 'json-schema-2020-12-preservation', 'json-schema-ref-no-deref'], true)
    || !in_array($version, ['2025-06-18', '2025-11-25', '2026-07-28'], true)) {
    fwrite(STDERR, "Expected a supported official loopback client scenario.\n");
    exit(2);
}

try {
    $client = new McpClient(new ClientConfig($url, timeout: 4, connectTimeout: 2, requestedVersion: $version));
    $client->initialize();
    if ($scenario !== 'tools_call') {
        $tools = $client->listTools(preserveSchemaObjects: true);
        if ($scenario === 'json-schema-ref-no-deref') {
            if ($tools === []) {
                throw new RuntimeException('Expected the canary tool to be listed.');
            }
            exit(0);
        }
        $byName = array_column($tools, null, 'name');
        $schema = $byName['json_schema_2020_12_tool']['inputSchema'] ?? null;
        if (!$schema instanceof stdClass || !isset($byName['json_schema_echo'])) {
            throw new RuntimeException('Expected a JSON object schema and an echo tool.');
        }
        $result = $client->callTool('json_schema_echo', ['schema' => $schema]);
        if (($result['isError'] ?? false) || ($result['content'][0]['text'] ?? '') !== 'echoed') {
            throw new RuntimeException('The schema echo tool did not succeed.');
        }
        exit(0);
    }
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
