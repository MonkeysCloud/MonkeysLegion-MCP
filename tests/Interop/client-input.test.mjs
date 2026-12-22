import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { createServer } from 'node:http';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';

const root = fileURLToPath(new URL('../../', import.meta.url));
const php = String.raw`
require 'vendor/autoload.php';
use MonkeysLegion\Mcp\Client\{ClientConfig, InputHandlers, McpClient};
$handlers = new InputHandlers(
    elicitation: static function (stdClass $params): array {
        fwrite(STDERR, "elicited\n");
        if ($params->message !== 'Pick one') { throw new RuntimeException('Unexpected form'); }
        return ['action' => 'decline'];
    },
    roots: static fn () => ['roots' => []],
    sampling: static fn (stdClass $params) => [
        'role' => 'assistant', 'model' => 'fixture', 'content' => ['type' => 'text', 'text' => 'fixed sample'],
    ],
    maxRounds: 1,
);
try {
    $client = new McpClient(new ClientConfig($argv[1], timeout: 3, requestedVersion: '2026-07-28', inputHandlers: $argv[2] === 'disabled' ? null : $handlers));
    echo json_encode($client->callTool('fixture', ['label' => 'fixed']), JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    echo json_encode(['error' => $error->getMessage()], JSON_THROW_ON_ERROR);
}
`;

for (const mode of ['complete', 'unsupported', 'bounded', 'disabled']) {
    test(`native PHP client input continuation: ${mode}`, { timeout: 8000 }, async () => {
        const requests = [];
        const server = createServer(async (request, response) => {
            const chunks = [];
            for await (const chunk of request) chunks.push(chunk);
            const body = JSON.parse(Buffer.concat(chunks));
            requests.push(body);
            const ask = { resultType: 'input_required', requestState: 'opaque-state', inputRequests: {
                form: { method: 'elicitation/create', params: { message: 'Pick one' } },
                roots: { method: 'roots/list', params: {} },
                sample: { method: 'sampling/createMessage', params: { messages: [], maxTokens: 32 } },
            } };
            if (mode === 'unsupported') ask.inputRequests.extra = { method: 'elicitation/create', params: { mode: 'url' } };
            const result = requests.length === 2 && mode === 'complete'
                ? { resultType: 'complete', content: [{ type: 'text', text: 'done' }] } : ask;
            response.writeHead(200, { 'Content-Type': 'application/json' });
            response.end(JSON.stringify({ jsonrpc: '2.0', id: body.id, result }));
        });
        await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
        try {
            const url = `http://127.0.0.1:${server.address().port}/mcp`;
            const { stdout, stderr } = await promisify(execFile)('php', ['-r', php, '--', url, mode], { cwd: root, timeout: 6000 });
            const result = JSON.parse(stdout);
            const [initial, retry] = requests;
            assert.equal(initial.method, 'tools/call');
            const capabilities = initial.params._meta['io.modelcontextprotocol/clientCapabilities'];
            if (mode === 'disabled') {
                assert.deepEqual(capabilities, {});
                assert.equal(requests.length, 1);
                assert.equal(result.resultType, 'input_required');
                assert.equal(stderr, '');
                return;
            }
            assert.deepEqual(capabilities, { elicitation: { form: {} }, roots: {}, sampling: {} });
            if (mode === 'unsupported') {
                assert.match(result.error, /did not enable/);
                assert.equal(requests.length, 1);
                assert.equal(stderr, '');
            } else {
                assert.equal(requests.length, 2);
                assert.notEqual(initial.id, retry.id);
                assert.deepEqual(retry.params, { ...initial.params, requestState: 'opaque-state',
                    inputResponses: { form: { action: 'decline' }, roots: { roots: [] },
                        sample: { role: 'assistant', model: 'fixture', content: { type: 'text', text: 'fixed sample' } } } });
                assert.equal(stderr, 'elicited\n');
                if (mode === 'bounded') assert.match(result.error, /round limit/);
                else assert.deepEqual(result.content, [{ type: 'text', text: 'done' }]);
            }
        } finally {
            await new Promise(resolve => server.close(resolve));
        }
    });
}
