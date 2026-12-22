import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { Client } from '@modelcontextprotocol/sdk/client/index.js';
import { StdioClientTransport } from '@modelcontextprotocol/sdk/client/stdio.js';

const fixture = fileURLToPath(new URL('../Fixtures/sdk-stdio-server.php', import.meta.url));

for (const version of ['2025-11-25', '2025-06-18']) {
    test(`TypeScript SDK ↔ PHP fixture (${version})`, { timeout: 10_000 }, async t => {
        const client = new Client({ name: 'ml-interop', version: '1.0.0' });
        const transport = new StdioClientTransport({ command: 'php', args: [fixture], stderr: 'pipe' });
        t.after(() => client.close());
        const errors = [];
        client.onerror = error => errors.push(error);
        // Use the public send interface to propose an older version, and record the actual
        // initialize reply. Client.connect otherwise always proposes its latest revision.
        const send = transport.send.bind(transport);
        transport.send = message => send(message.method === 'initialize'
            ? { ...message, params: { ...message.params, protocolVersion: version } } : message);
        const replies = [];
        const start = transport.start.bind(transport);
        transport.start = () => {
            const receive = transport.onmessage;
            transport.onmessage = (message, extra) => {
                if (message.result?.protocolVersion) replies.push(message.result.protocolVersion);
                receive?.(message, extra);
            };
            return start();
        };
        await client.connect(transport, { timeout: 3000 });
        assert.deepEqual(replies, [version]);
        assert.equal(client.getServerVersion().name, 'ml-stdio-fixture');
        await client.ping();
        const { tools } = await client.listTools();
        assert.deepEqual(tools.map(tool => tool.name).sort(), ['failure', 'greet']);
        assert.deepEqual(tools.find(tool => tool.name === 'greet').inputSchema.required, ['name']);
        const greeting = await client.callTool({ name: 'greet', arguments: { name: 'SDK' } });
        assert.equal(greeting.isError ?? false, false);
        assert.deepEqual(greeting.content, [{ type: 'text', text: 'welcome, SDK' }]);
        const failure = await client.callTool({ name: 'failure' });
        assert.equal(failure.isError, true);
        const { resources } = await client.listResources();
        assert.deepEqual(resources.map(resource => resource.uri), ['fixture://static']);
        assert.equal((await client.readResource({ uri: 'fixture://static' })).contents[0].text, 'welcome');
        const { resourceTemplates } = await client.listResourceTemplates();
        assert.deepEqual(resourceTemplates.map(template => template.uriTemplate), ['fixture://items/{id}']);
        const item = await client.readResource({ uri: 'fixture://items/42' });
        assert.deepEqual(JSON.parse(item.contents[0].text), { id: '42' });
        const { prompts } = await client.listPrompts();
        assert.deepEqual(prompts.map(prompt => prompt.name), ['introduction']);
        const prompt = await client.getPrompt({ name: 'introduction', arguments: { name: 'SDK' } });
        assert.match(prompt.messages[0].content.text, /SDK/);
        assert.deepEqual(errors, []);
    });
}
