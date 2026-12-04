#!/usr/bin/env bash
set -euo pipefail
[[ "${GITHUB_ACTIONS:-}" == true ]]
root="$(mktemp -d "$RUNNER_TEMP/pla-parallel.XXXXXXXX")"
pid=""
trap '[[ -z "$pid" ]] || kill "$pid" 2>/dev/null || true; rm -rf -- "$root"' EXIT
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=127.0.0.1' -addext 'subjectAltName=IP:127.0.0.1' -keyout "$root/key.pem" -out "$root/cert.pem" >/dev/null 2>&1
python ai-workspace/tests/parallel-fixture.py "$root/cert.pem" "$root/key.pem" "$root/port" &
pid=$!
for i in {1..50}; do [[ ! -s "$root/port" ]] || break; sleep 0.1; done
test -s "$root/port"
php -d memory_limit=128M ai-workspace/tests/parallel-probe.php "$(cat "$root/port")" "$root/cert.pem"
