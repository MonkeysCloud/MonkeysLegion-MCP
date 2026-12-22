#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
mode=${1:-targeted}
[[ $# -le 1 && ( $mode == targeted || $mode == requirements ) ]] || { echo 'Usage: http-conformance.sh [targeted|requirements]' >&2; exit 2; }
work=$(mktemp -d)
# Optionally keep the CLI's JSON reports for triage. Credentials and server
# logs stay in the temporary directory and are always removed.
reports=${ML_MCP_CONFORMANCE_REPORT_DIR:-$work/reports}
server=''
cleanup() {
    if [[ -n $server ]]; then kill -- "-$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; fi
    rm -rf "$work"
}
trap cleanup EXIT
# Install the pinned CLI before any fixture secrets exist.
cli=$(env -u ML_MCP_FIXTURE_TOKEN -u ML_MCP_FIXTURE_KEY npm exec --yes --package=@modelcontextprotocol/conformance@0.2.0 -- which conformance)
key=$(php -r 'echo bin2hex(random_bytes(64));')
port=${ML_MCP_FIXTURE_PORT:-18479}
[[ $port =~ ^[1-9][0-9]{0,4}$ ]] && (( port <= 65535 )) || { echo 'Invalid fixture port' >&2; exit 1; }
export ML_MCP_FIXTURE_URL="http://127.0.0.1:$port/mcp"
mkdir -m 700 "$work/public" "$work/sessions"
ML_MCP_FIXTURE_TOKEN=$(ML_MCP_FIXTURE_KEY="$key" php -r '
require "vendor/autoload.php";
$resource = getenv("ML_MCP_FIXTURE_URL");
echo Firebase\JWT\JWT::encode(["iss" => dirname($resource) . "/issuer", "aud" => $resource,
    "sub" => "fixture-run", "client_id" => "conformance", "scope" => "fixture:read", "exp" => time() + 300],
    hex2bin(getenv("ML_MCP_FIXTURE_KEY")), "HS512", "fixture");')
# The handshake client answers a server request on a second POST while the
# originating SSE response is open. Keep the development-server workers in
# their own process group so cleanup stops all of them.
set -m
PHP_CLI_SERVER_WORKERS=4 ML_MCP_FIXTURE_KEY="$key" ML_MCP_FIXTURE_SESSIONS="$work/sessions" php -S "127.0.0.1:$port" -t "$work/public" "$PWD/tests/Fixtures/sdk-http-server.php" >"$work/server.log" 2>&1 &
server=$!
limited_token=$(ML_MCP_FIXTURE_KEY="$key" php -r '
require "vendor/autoload.php";
$resource = getenv("ML_MCP_FIXTURE_URL");
echo Firebase\JWT\JWT::encode(["iss" => dirname($resource) . "/issuer", "aud" => $resource,
    "sub" => "fixture-run", "client_id" => "conformance", "scope" => "other:read", "exp" => time() + 300],
    hex2bin(getenv("ML_MCP_FIXTURE_KEY")), "HS512", "fixture");')
unset key
export ML_MCP_FIXTURE_TOKEN
ready=''
for attempt in {1..30}; do
    kill -0 "$server" 2>/dev/null || { cat "$work/server.log" >&2; exit 1; }
    status=$(curl --noproxy '*' -s -o /dev/null -w '%{http_code}' --max-time 1 "$ML_MCP_FIXTURE_URL" || true)
    if [[ $status == 401 ]]; then ready=yes; break; fi
    sleep .1
done
[[ $ready == yes ]] || { cat "$work/server.log" >&2; exit 1; }
mkdir -p "$reports"
reports=$(mktemp -d "$reports/run.XXXXXXXX")
if [[ -n ${ML_MCP_CONFORMANCE_REPORT_DIR:-} ]]; then printf 'Conformance reports: %s\n' "$reports"; fi
# Confirm that the installed middleware is reachable with our per-run credential.
status=$(curl --noproxy '*' -s -o /dev/null -w '%{http_code}' --max-time 2 \
    -H "Authorization: Bearer $ML_MCP_FIXTURE_TOKEN" "$ML_MCP_FIXTURE_URL")
[[ $status == 405 ]] || { echo "Unexpected authenticated GET status: $status" >&2; exit 1; }
status=$(curl --noproxy '*' -s -o /dev/null -D "$work/challenge" -w '%{http_code}' --max-time 2 \
    -H "Authorization: Bearer $limited_token" -H 'Content-Type: application/json' \
    -H 'Accept: application/json, text/event-stream' \
    -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"test_simple_text"}}' "$ML_MCP_FIXTURE_URL")
unset limited_token
[[ $status == 403 ]] && grep -qi '^WWW-Authenticate: .*error="insufficient_scope"' "$work/challenge" \
    || { echo "Unexpected missing-scope challenge (HTTP $status)" >&2; exit 1; }

if [[ $mode == requirements ]]; then
    # The tool provides frozen requirement sets for these two revisions only.
    # Preserve failures: unsupported scenarios are not a successful run.
    status=0
    for revision in 2025-11-25 2026-07-28; do
        node --import "$PWD/tests/Interop/http-fixture-auth.mjs" "$cli" server \
            --url "$ML_MCP_FIXTURE_URL" --requirements "$revision" \
            --timeout 3000 --output-dir "$reports/$revision" || status=1
    done
    exit "$status"
fi

for revision in 2025-06-18 2025-11-25 2026-07-28; do
    scenarios=(tools-list tools-call-simple-text tools-call-error tools-call-image tools-call-audio
        tools-call-embedded-resource tools-call-mixed-content resources-list resources-read-text resources-read-binary
        resources-templates-read prompts-list prompts-get-simple prompts-get-with-args
        prompts-get-embedded-resource prompts-get-with-image)
    if [[ $revision != 2025-06-18 ]]; then
        scenarios+=(json-schema-2020-12)
    fi
    if [[ $revision == 2026-07-28 ]]; then
        scenarios+=(sep-2164-resource-not-found input-required-result-basic-elicitation
            input-required-result-basic-sampling input-required-result-basic-list-roots
            input-required-result-multiple-input-requests input-required-result-result-type
            input-required-result-capability-check input-required-result-request-state
            input-required-result-multi-round input-required-result-tampered-state
            input-required-result-non-tool-request input-required-result-missing-input-response
            input-required-result-unsupported-methods input-required-result-ignore-extra-params
            input-required-result-validate-input server-stateless
            http-header-validation http-custom-header-server-validation)
    else
        scenarios+=(server-initialize ping server-session-lifecycle tools-call-with-progress
            tools-call-with-logging tools-call-sampling tools-call-elicitation
            resources-subscribe resources-unsubscribe)
        if [[ $revision == 2025-11-25 ]]; then
            scenarios+=(elicitation-sep1034-defaults elicitation-sep1330-enums)
        fi
    fi
    for scenario in "${scenarios[@]}"; do
        result="$reports/$revision/$scenario"
        mkdir -p "$result"
        node --import "$PWD/tests/Interop/http-fixture-auth.mjs" "$cli" server \
            --url "$ML_MCP_FIXTURE_URL" --spec-version "$revision" --scenario "$scenario" \
            --timeout 10000 --output-dir "$result"
        node --input-type=module - "$result" <<'JS'
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
const root = process.argv[2];
const paths = readdirSync(root, { recursive: true }).filter(path => path.endsWith('checks.json'));
const checks = paths.flatMap(path => JSON.parse(readFileSync(join(root, path), 'utf8')));
if (!checks.some(check => check.status === 'SUCCESS') || checks.some(check => check.status === 'FAILURE')) {
    throw new Error('Expected a nonempty passing conformance scenario');
}
JS
    done
done
