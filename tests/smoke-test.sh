#!/usr/bin/env bash
#
# Starts the runner in the given image without a licence key, and checks that it
# prints valid JSON on stdout, and nothing at all on stderr.
#
# Usage: tests/smoke-test.sh <image>
set -euo pipefail

image="${1:?Usage: $0 <image>}"
stdout=$(mktemp)
stderr=$(mktemp)
trap 'rm -f "$stdout" "$stderr"' EXIT

fail() {
    echo "Smoke test failed for ${image}: $1" >&2
    echo "--- stdout" >&2
    cat "$stdout" >&2
    echo "--- stderr" >&2
    cat "$stderr" >&2
    exit 1
}

# The image should already be available locally. Pulling it would write progress
# to stderr, and could mean we test something else than what we just built.
code=0
docker run --rm --pull=never -e REPO_TOKEN=dummy -e PROJECT_URL=https://github.com/example/example "$image" \
    >"$stdout" 2>"$stderr" || code=$?

# Without a licence key the runner exits with code 1.
[ "$code" -eq 1 ] || fail "expected exit code 1, got ${code}"
[ ! -s "$stderr" ] || fail "expected nothing on stderr"
jq -es 'length == 1 and (.[0] | type == "array" and length == 1 and (.[0].message | startswith("No licence key found")))' \
    "$stdout" >/dev/null 2>&1 || fail "unexpected output on stdout"

echo "Smoke test passed for ${image}"
