#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cli=$(npm exec --yes --package=@modelcontextprotocol/conformance@0.2.0 -- which conformance)
for revision in 2025-06-18 2025-11-25 2026-07-28; do
    result="$work/$revision"
    node "$cli" client --command 'php tests/Fixtures/conformance-client.php' \
        --scenario tools_call --spec-version "$revision" --timeout 10000 --output-dir "$result"
    node --input-type=module - "$result" <<'JS'
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
const root = process.argv[2];
const paths = readdirSync(root, { recursive: true }).filter(path => path.endsWith('checks.json'));
const checks = paths.flatMap(path => JSON.parse(readFileSync(join(root, path), 'utf8')));
if (!checks.some(check => check.id === 'tool-add-numbers' && check.status === 'SUCCESS')
    || !checks.some(check => check.id === 'wire-schema-valid' && check.status === 'SUCCESS')
    || checks.some(check => check.status === 'FAILURE')) {
    throw new Error('Expected passing tool execution and wire validation');
}
JS
done
