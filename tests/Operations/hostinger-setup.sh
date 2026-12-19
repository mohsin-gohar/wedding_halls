#!/usr/bin/env bash
# Synthetic command-line checks. Never calls PHP, Composer or a real host.
set -euo pipefail

script="$(cd "$(dirname "$0")/../.." && pwd)/deploy-hostinger.sh"
fixture="$(mktemp -d)"
trap 'rm -rf "$fixture"' EXIT
export COMMAND_LOG="$fixture/commands"
mkdir "$fixture/bin"

cat > "$fixture/bin/php" <<'SH'
#!/bin/sh
printf 'php %s\n' "$*" >> "$COMMAND_LOG"
case "$*" in
    'artisan down') exit "${FAKE_DOWN_EXIT:-0}" ;;
    'artisan hostinger:setup') exit "${FAKE_SETUP_EXIT:-0}" ;;
esac
SH
cat > "$fixture/bin/composer" <<'SH'
#!/bin/sh
printf 'composer %s\n' "$*" >> "$COMMAND_LOG"
SH
chmod +x "$fixture/bin/php" "$fixture/bin/composer"
export PATH="$fixture/bin:$PATH"

: > "$COMMAND_LOG"
bash "$script" --dry-run --skip-migrate >/dev/null
test "$(cat "$COMMAND_LOG")" = 'php artisan hostinger:setup --dry-run --skip-migrate'

: > "$COMMAND_LOG"
if bash "$script" --preview >/dev/null 2>&1; then
    echo 'FAIL: unknown option accepted' >&2
    exit 1
fi
test ! -s "$COMMAND_LOG"

: > "$COMMAND_LOG"
if FAKE_DOWN_EXIT=8 bash "$script" >/dev/null 2>&1; then
    echo 'FAIL: maintenance step failed but wrapper succeeded' >&2
    exit 1
fi
test "$(cat "$COMMAND_LOG")" = 'php artisan down'

: > "$COMMAND_LOG"
if FAKE_SETUP_EXIT=9 bash "$script" >"$fixture/output" 2>&1; then
    echo 'FAIL: setup step failed but wrapper succeeded' >&2
    exit 1
fi
grep -Fxq 'php artisan hostinger:setup' "$COMMAND_LOG"
! grep -Fxq 'php artisan up' "$COMMAND_LOG"
grep -Fq 'use the rollback procedure' "$fixture/output"

: > "$COMMAND_LOG"
bash "$script" --skip-migrate >/dev/null
grep -Fxq 'php artisan hostinger:setup --skip-migrate' "$COMMAND_LOG"
test "$(tail -n 1 "$COMMAND_LOG")" = 'php artisan up'

echo 'Hostinger shell wrapper: 5 synthetic checks passed.'
