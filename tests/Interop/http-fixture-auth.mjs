import http from 'node:http';
import { syncBuiltinESMExports } from 'node:module';

// The CLI uses fetch and, for raw-header checks, node:http. Attach the per-run
// credential only on the exact HTTP fixture route.
const endpoint = new URL(process.env.ML_MCP_FIXTURE_URL ?? '');
const token = process.env.ML_MCP_FIXTURE_TOKEN ?? '';
if (endpoint.protocol !== 'http:' || endpoint.hostname !== '127.0.0.1' || !endpoint.port
    || endpoint.pathname !== '/mcp' || endpoint.search || endpoint.hash || endpoint.username || endpoint.password
    || !/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/.test(token)) {
    throw new Error('Expected a loopback fixture URL and disposable fixture token.');
}

const originalFetch = globalThis.fetch;
globalThis.fetch = function fixtureFetch(input, init) {
    const url = input instanceof Request ? input.url : String(input);
    if (url !== endpoint.href) return originalFetch(input, init);
    const headers = new Headers(init?.headers ?? (input instanceof Request ? input.headers : undefined));
    if (!headers.has('Authorization')) headers.set('Authorization', `Bearer ${token}`);
    return originalFetch(input, { ...init, headers, redirect: 'error' });
};

const originalRequest = http.request;
http.request = function fixtureRequest(options, ...rest) {
    const request = originalRequest.call(this, options, ...rest);
    if (options?.hostname === endpoint.hostname && String(options.port) === endpoint.port
        && options.path === endpoint.pathname && request.protocol === endpoint.protocol
        && !options.socketPath && !options.createConnection && options.agent === undefined
        && request.getHeader('Host') === endpoint.host
        && request.method === 'POST' && !request.hasHeader('Authorization')) {
        request.setHeader('Authorization', `Bearer ${token}`);
    }
    return request;
};
syncBuiltinESMExports();
