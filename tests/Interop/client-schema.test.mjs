import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { createServer } from 'node:http';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';

const root = fileURLToPath(new URL('../../', import.meta.url));
const schema = { type: 'object', properties: { open: {} }, $defs: {}, required: [] };
const php = String.raw`
require 'vendor/autoload.php';
$client = new MonkeysLegion\Mcp\Client\McpClient(new MonkeysLegion\Mcp\Client\ClientConfig($argv[1], timeout: 3));
$default = $client->listTools()[0]['inputSchema'];
if (!is_array($default) || !is_array($default['properties'])) {
    throw new RuntimeException('The default associative-array API changed.');
}
$schema = $client->listTools(preserveSchemaObjects: true)[0]['inputSchema'];
echo json_encode($schema, JSON_THROW_ON_ERROR);
`;

for (const contentType of ['application/json', 'text/event-stream']) {
    test(`client retains empty schema objects over ${contentType}`, async () => {
        const server = createServer(async (request, response) => {
            const chunks = [];
            for await (const chunk of request) chunks.push(chunk);
            const { id } = JSON.parse(Buffer.concat(chunks));
            const result = { tools: [{ name: 'schema', inputSchema: schema }] };
            const frame = JSON.stringify({ jsonrpc: '2.0', id, result });
            response.writeHead(200, { 'Content-Type': contentType });
            response.end(contentType === 'text/event-stream' ? `event: message\ndata: ${frame}\n\n` : frame);
        });
        await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
        try {
            const url = `http://127.0.0.1:${server.address().port}/mcp`;
            const { stdout } = await promisify(execFile)('php', ['-r', php, '--', url], { cwd: root, timeout: 5000 });
            assert.deepEqual(JSON.parse(stdout), schema);
        } finally {
            await new Promise(resolve => server.close(resolve));
        }
    });
}
