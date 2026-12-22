#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cli=$(npm exec --yes --package=@modelcontextprotocol/conformance@0.2.0 -- which conformance)
run_scenario() {
    local revision=$1 scenario=$2
    shift 2
    local result="$work/$revision/$scenario"
    node "$cli" client --command 'php tests/Fixtures/conformance-client.php' \
        --scenario "$scenario" --spec-version "$revision" --timeout 10000 --output-dir "$result"
    node --input-type=module - "$result" "$@" <<'JS'
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
const root = process.argv[2];
const paths = readdirSync(root, { recursive: true }).filter(path => path.endsWith('checks.json'));
const checks = paths.flatMap(path => JSON.parse(readFileSync(join(root, path), 'utf8')));
for (const id of process.argv.slice(3)) {
    if (!checks.some(check => check.id === id && check.status === 'SUCCESS')) {
        throw new Error(`Expected a passing ${id} check`);
    }
}
if (checks.some(check => check.status === 'FAILURE')) {
    throw new Error('Client reported a failed check');
}
JS
}
for revision in 2025-06-18 2025-11-25 2026-07-28; do
    run_scenario "$revision" tools_call tool-add-numbers wire-schema-valid
done
for revision in 2025-11-25 2026-07-28; do
    run_scenario "$revision" json-schema-2020-12-preservation json-schema-2020-12-client-tool-found wire-schema-valid
done
run_scenario 2026-07-28 json-schema-ref-no-deref sep-2106-no-network-ref-deref
