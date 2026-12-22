# SDK HTTP coordinated release checklist

This candidate changes the legacy HTTP default: requests no longer reach the MCP server without configured authentication. Keep the security changes in private review until the maintainer authorizes a coordinated release. The SDK adapters are opt-in, and local stdio clients need no HTTP credentials.

## Candidate acceptance

- Run `composer validate --strict`, `composer audit --locked`, `vendor/bin/phpunit --fail-on-skipped`, `npm --prefix tests/Interop test`, and `bash tests/Interop/http-conformance.sh`. The workflow repeats the tests on PHP 8.4 and 8.5. Check the actual job results for the exact candidate commit.
- Review upgrade impact for legacy HTTP mounts and downstream consumers. Confirm the release version against the package's existing `1.x` line; do not retag `1.0.0` or bundle unrelated framework changes.
- Deploy a disposable HTTPS endpoint with the intended issuer, audience, ingress limits, and shared session storage. Confirm protected-resource discovery, a real authorization flow, scope step-up, session owner isolation, token rotation and session expiry, POST progress delivery through the proxy, and DELETE teardown. The local fixture signs its own disposable tokens; it is not a substitute for that deployment check.
- The current official CLI coverage is targeted. CLI 0.2.0 has no bearer option; the fixture adapter supplies credentials to `fetch`, but the standard-header scenario also makes requests through another HTTP client. Do not interpret its authentication failures as protocol results or weaken authentication to make that scenario pass. Standalone GET SSE, stream replay/resumption, live subscriptions, and hosted authorization-server testing are not attested.

## Coordinated publication

1. Obtain the maintainer's approval of the reviewed commit, target version, disclosure plan, and exact publication window. Confirm the public default branch and upstream SDK versions still match what was reviewed. Resolve differences privately and rerun checks if needed.
2. Use the approved release or advisory process to land the reviewed patch and publish the package together. Do not push an undisclosed security branch publicly, bypass protection, or publish an unreviewed candidate.
3. Verify the version and source reference on Packagist. In a new Composer home and empty workspace, install the tagged package with stable settings and add the supported SDK/JWT dependencies if testing OAuth. Rerun the pinned fixtures against the installed package and verify legacy and stdio compatibility. Then record the public release and distribution evidence.
