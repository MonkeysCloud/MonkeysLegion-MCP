// The conformance CLI has no bearer-header option. Add a disposable credential
// only to fetches for this exact fixture endpoint; never follow redirects with it.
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
