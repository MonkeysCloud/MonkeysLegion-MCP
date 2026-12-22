import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { createHmac, randomBytes } from 'node:crypto';
import { mkdtemp, rm } from 'node:fs/promises';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { once } from 'node:events';
import test from 'node:test';
import { Client } from '@modelcontextprotocol/sdk/client/index.js';
import { StdioClientTransport } from '@modelcontextprotocol/sdk/client/stdio.js';
import { CreateMessageRequestSchema, ElicitRequestSchema, ListRootsRequestSchema } from '@modelcontextprotocol/sdk/types.js';

const fixture = name => fileURLToPath(new URL(`../Fixtures/${name}`, import.meta.url));

test('SDK stdio gateway forwards scoped client interactions', { timeout: 10_000 }, async t => {
    const client = new Client({ name: 'gateway-test', version: '1' }, {
        capabilities: { sampling: {}, roots: {}, elicitation: { form: {} } },
    });
    t.after(() => client.close());
    client.setRequestHandler(CreateMessageRequestSchema, ({ params }) => {
        assert.equal(params.messages[0].content.text, 'fixture prompt');
        return { role: 'assistant', model: 'fixture', content: { type: 'text', text: 'fixed sample' } };
    });
    client.setRequestHandler(ListRootsRequestSchema, () => ({ roots: [{ uri: 'file:///fixture', name: 'fixture' }] }));
    client.setRequestHandler(ElicitRequestSchema, ({ params }) => {
        assert.equal(params.message, 'Choose a color');
        return { action: 'accept', content: { color: 'blue' } };
    });
    await client.connect(new StdioClientTransport({ command: 'php', args: [fixture('sdk-stdio-server.php'), '--gateway'] }));
    for (const [name, args, expected] of [
        ['fixture_sample', {}, 'fixed sample'], ['fixture_roots', {}, 'roots: 1'],
        ['fixture_elicit', { label: 'paint' }, 'paint: blue'],
    ]) {
        const result = await client.callTool({ name, arguments: args }, undefined, { timeout: 4500 });
        assert.equal(result.isError ?? false, false);
        assert.deepEqual(result.content, [{ type: 'text', text: expected }]);
    }
});

test('modern HTTP elicitation state is bound to arguments and OAuth subject', { timeout: 15_000 }, async t => {
    const probe = createServer();
    await new Promise(resolve => probe.listen(0, '127.0.0.1', resolve));
    const { port } = probe.address();
    await new Promise(resolve => probe.close(resolve));
    const state = await mkdtemp(join(tmpdir(), 'ml-gateway-'));
    const key = randomBytes(64);
    const origin = `http://127.0.0.1:${port}`;
    const child = spawn('php', ['-S', `127.0.0.1:${port}`, fixture('sdk-http-server.php')], {
        env: { ...process.env, ML_MCP_FIXTURE_KEY: key.toString('hex'), ML_MCP_FIXTURE_SESSIONS: state, ML_MCP_FIXTURE_GATEWAY: '1' },
        stdio: ['ignore', 'ignore', 'pipe'],
    });
    let stderr = '';
    child.stderr.on('data', chunk => { stderr += chunk; });
    const exited = once(child, 'exit');
    t.after(async () => { child.kill(); await exited; await rm(state, { recursive: true, force: true }); });
    const endpoint = `${origin}/mcp`;
    const b64 = value => Buffer.from(JSON.stringify(value)).toString('base64url');
    const token = (sub, scope) => {
        const unsigned = `${b64({ alg: 'HS512', kid: 'fixture' })}.${b64({
            iss: `${origin}/issuer`, aud: endpoint, sub, client_id: 'fixture', scope, exp: Math.floor(Date.now() / 1000) + 120,
        })}`;
        return `${unsigned}.${createHmac('sha512', key).update(unsigned).digest('base64url')}`;
    };
    const version = '2026-07-28';
    const call = async ({ subject = 'owner', scope = 'fixture:read', label = 'paint', capabilities = { elicitation: { form: {} } }, ...retry } = {}) => {
        const response = await fetch(endpoint, {
            method: 'POST', signal: AbortSignal.timeout(3000),
            headers: { authorization: `Bearer ${token(subject, scope)}`, 'content-type': 'application/json',
                accept: 'application/json, text/event-stream', 'mcp-protocol-version': version,
                'mcp-method': 'tools/call', 'mcp-name': 'fixture_elicit' },
            body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'tools/call', params: {
                name: 'fixture_elicit', arguments: { label }, ...retry,
                _meta: { 'io.modelcontextprotocol/protocolVersion': version,
                    'io.modelcontextprotocol/clientCapabilities': capabilities },
            } }),
        });
        const body = await response.text();
        try {
            return { status: response.status, body: body === '' ? {} : JSON.parse(body) };
        } catch (error) {
            throw new Error(`Unexpected fixture reply (${response.status}): ${body}\n${stderr}`, { cause: error });
        }
    };
    for (let i = 0; !stderr.includes('started'); i++) {
        assert.ok(i < 60 && child.exitCode === null, stderr || 'PHP fixture did not start');
        await new Promise(resolve => setTimeout(resolve, 25));
    }
    assert.equal((await call({ scope: '' })).status, 403);
    assert.equal((await call({ capabilities: {} })).body.error?.code, -32021);
    const first = await call();
    assert.equal(first.body.result?.resultType, 'input_required', JSON.stringify(first));
    assert.equal(first.body.result.inputRequests.color.method, 'elicitation/create');
    const second = await call({ inputResponses: { color: { action: 'accept', content: { color: 'green' } } } });
    const { inputRequests, requestState } = second.body.result;
    assert.equal(inputRequests.confirm.method, 'elicitation/create');
    assert.ok(requestState);
    const retry = { requestState, inputResponses: { confirm: { action: 'accept', content: { confirm: true } } } };
    for (const invalid of [{ subject: 'other' }, { label: 'different' }, { requestState: `${requestState}x` }]) {
        const rejected = await call({ ...retry, ...invalid });
        assert.ok(rejected.status >= 400 && rejected.body.error, JSON.stringify(rejected));
    }
    const complete = await call(retry);
    assert.deepEqual(complete.body.result?.content, [{ type: 'text', text: 'paint: green' }], JSON.stringify(complete));
    const declined = await call({ requestState, inputResponses: { confirm: { action: 'decline' } } });
    assert.deepEqual(declined.body.result?.content, [{ type: 'text', text: 'declined' }]);
});
