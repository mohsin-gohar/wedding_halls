#!/usr/bin/env bash
# Exercise the real wrapper in an isolated checkout with dependency stubs.
set -euo pipefail

script="$(cd "$(dirname "$0")/../.." && pwd)/deploy/deploy.sh"
fixture="$(mktemp -d)"
trap 'rm -rf "$fixture"' EXIT
export COMMAND_LOG="$fixture/commands"
mkdir -p "$fixture"/{bin,app/deploy}
cp "$script" "$fixture/app/deploy/deploy.sh"

cat > "$fixture/bin/php" <<'SH'
#!/bin/sh
printf '%s %s\n' "${0##*/}" "$*" >> "$COMMAND_LOG"
case "$*" in
    'artisan down --render=errors::503') exit "${FAKE_DOWN_EXIT:-0}" ;;
    'artisan migrate --force') exit "${FAKE_MIGRATE_EXIT:-0}" ;;
esac
SH
cat > "$fixture/bin/stub" <<'SH'
#!/bin/sh
printf '%s %s\n' "${0##*/}" "$*" >> "$COMMAND_LOG"
SH
chmod +x "$fixture/bin/php" "$fixture/bin/stub"
for binary in git composer npm chown chmod; do
    ln -s stub "$fixture/bin/$binary"
done
export PATH="$fixture/bin:$PATH"

: > "$COMMAND_LOG"
if FAKE_DOWN_EXIT=8 bash "$fixture/app/deploy/deploy.sh" >"$fixture/output" 2>&1; then
    echo 'FAIL: maintenance step failed but wrapper succeeded' >&2
    exit 1
fi
test "$(cat "$COMMAND_LOG")" = 'php artisan down --render=errors::503'
grep -Fq 'No deployment steps were run' "$fixture/output"

: > "$COMMAND_LOG"
if FAKE_MIGRATE_EXIT=9 bash "$fixture/app/deploy/deploy.sh" >"$fixture/output" 2>&1; then
    echo 'FAIL: migration step failed but wrapper succeeded' >&2
    exit 1
fi
test "$(tail -n 1 "$COMMAND_LOG")" = 'php artisan migrate --force'
! grep -Fxq 'php artisan up' "$COMMAND_LOG"
grep -Fq 'follow the rollback procedure' "$fixture/output"

: > "$COMMAND_LOG"
(cd "$fixture"; bash "$fixture/app/deploy/deploy.sh") >"$fixture/output" 2>&1
test "$(head -n 1 "$COMMAND_LOG")" = 'php artisan down --render=errors::503'
test "$(tail -n 1 "$COMMAND_LOG")" = 'php artisan up'
grep -Fxq 'git pull --ff-only' "$COMMAND_LOG"
grep -Fxq 'php artisan queue:restart' "$COMMAND_LOG"

echo 'VPS deploy wrapper: 3 synthetic checks passed.'
