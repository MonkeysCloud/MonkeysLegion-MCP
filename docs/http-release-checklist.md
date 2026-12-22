# SDK HTTP coordinated release checklist

This candidate changes the legacy HTTP default: requests no longer reach the MCP server without configured authentication. Keep the security changes in private review until the maintainer authorizes a coordinated release. The SDK adapters are opt-in, and local stdio clients need no HTTP credentials.

## Candidate acceptance

- Run `composer validate --strict`, `composer audit --locked`, `vendor/bin/phpunit --fail-on-skipped`, `npm --prefix tests/Interop test`, and `bash tests/Interop/http-conformance.sh`. The workflow repeats the tests on PHP 8.4 and 8.5. Check the actual job results for the exact candidate commit.
- Review upgrade impact for legacy HTTP mounts and downstream consumers. Use the package's existing 2.x release line; do not move existing tags or bundle unrelated framework changes.
- Deploy a disposable HTTPS endpoint with the intended issuer, audience, ingress limits, and shared session storage. Confirm protected-resource discovery, a real authorization flow, scope step-up, session owner isolation, token rotation and session expiry, POST progress delivery through the proxy, and DELETE teardown. The local fixture signs its own disposable tokens; it is not a substitute for that deployment check.
- The current official CLI coverage is targeted. CLI 0.2.0 has no bearer option; the fixture adapter supplies credentials to `fetch`, but the standard-header scenario also makes requests through another HTTP client. Do not interpret its authentication failures as protocol results or weaken authentication to make that scenario pass. Standalone GET SSE, stream replay/resumption, live subscriptions, and hosted authorization-server testing are not attested.

## Frozen requirements sweep

Run `bash tests/Interop/http-conformance.sh requirements` to run the official server requirements sets for `2025-11-25` and `2026-07-28`. It uses the same authenticated loopback fixture as the targeted suite, retains the CLI's failing exit status, and does not supply an expected-failure baseline. The CLI does not publish a frozen set for `2025-06-18`; the targeted suite still exercises that version.

The targeted suite passes 73 scenarios / 176 checks, including all 14 modern input-required scenarios. The requirements sweep is **not green**: 64 passed / 8 failed for `2025-11-25`, and 135 passed / 48 failed for `2026-07-28`. The latter raw total includes 11 failing unscored scenarios; the CLI reports those separately. Remaining gaps are handshake-era HTTP logging, sampling and elicitation, resource subscriptions, stateless and header cases, and experimental Tasks. DNS/header failures must be classified against the authenticated harness before attributing them to the adapter. The runner describes its DNS-rebinding scenario as applying to localhost servers without TLS **and without authentication**; this fixture requires authentication, so that scenario is out of scope for this run. The middleware's own Host and Origin rejection tests still apply. Keep the raw sweep totals rather than treating the out-of-scope check as a pass. The sweep does not verify a hosted OAuth issuer.

## Client interoperability

Run `bash tests/Interop/client-conformance.sh` for the official `tools_call` scenario against `McpClient` on `2025-06-18`, `2025-11-25`, and `2026-07-28`. The runner also tests JSON Schema 2020-12 preservation on `2025-11-25` and `2026-07-28` and verifies that the client does not fetch a network `$ref` on `2026-07-28`. The PHP client keeps associative arrays by default; use `listTools(preserveSchemaObjects: true)` to keep nested JSON objects as `stdClass` when re-encoding a tool schema. This coverage does not include the client OAuth suites, streaming notifications, session recovery, or full frozen client requirements.

## Opt-in interactive tools

Register a trusted callback with `McpServer::addGatewayTool($name, $description, $schema, $handler, scopes: [...])`. The callback receives `(array $arguments, Mcp\Server\ClientGateway $client, Mcp\Server\RequestContext $context)`; existing two-argument closures still work. It can return an SDK `InputRequiredResult` directly. Use `$context->getInputContext()` to read typed answers on retry and `$context->mintRequestState()` when a continuation must carry state. A `PromptDefinition` with a `gatewayHandler` closure can also use gateway elicitation; it is hidden from the legacy adapter. Use the gateway for progress and check the client's advertised capabilities before making requests. The legacy adapter hides these tools; SDK stdio enables them. In SDK HTTP, they are visible only with OAuth-backed sessions or an OAuth request-state signing key, and existing per-tool scopes still apply.

With handshake-era stdio, the loopback fixture verifies sampling, roots, and form elicitation. For `2026-07-28`, the SDK can replay `ClientGateway::elicit()` across HTTP requests. Set `requestStateKey` to a dedicated secret of at least 32 random bytes shared by all instances serving the endpoint. Minted values expire and are bound to the subject and originating request. Signing neither encrypts the state nor makes it single-use; use only non-sensitive inputs, treat all answers as untrusted, and keep code before the last ask free of side effects because the callback runs again on retry. Do not treat client-supplied answers as authorization.

The release tests exercise two sequential form asks, decline, missing capability and scope, and rejection of wrong-subject, changed-argument and invalid state. The official modern scenarios verify sampling, roots, form elicitation, combined asks, signed state, multiple rounds, and prompt continuations. They do not attest to concurrent handshake-era HTTP interactions, automatic input handling in the native PHP client, or a hosted OAuth authorization flow.

## Coordinated publication

1. Obtain the maintainer's approval of the reviewed commit, target version, disclosure plan, and exact publication window. Confirm the public default branch and upstream SDK versions still match what was reviewed. Resolve differences privately and rerun checks if needed.
2. Use the approved release or advisory process to land the reviewed patch and publish the package together. Do not push an undisclosed security branch publicly, bypass protection, or publish an unreviewed candidate.
3. Verify the version and source reference on Packagist. In a new Composer home and empty workspace, install the tagged package with stable settings and add the supported SDK/JWT dependencies if testing OAuth. Rerun the pinned fixtures against the installed package and verify legacy and stdio compatibility. Then record the public release and distribution evidence.
