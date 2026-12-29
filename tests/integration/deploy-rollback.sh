#!/usr/bin/env bash
# Exercise the real link switch and rollback without contacting a live domain.
set -euo pipefail
sandbox=$(mktemp -d)
export RELEASE_ROOT="$sandbox/releases" LIVE_LINK="$sandbox/live" APP_URL=https://example.invalid
mkdir -p "$RELEASE_ROOT/shared/storage" "$sandbox/previous" "$sandbox/bin"
touch "$RELEASE_ROOT/shared/.env" "$sandbox/previous/artisan"
ln -s "$sandbox/previous" "$LIVE_LINK"
export PATH="$sandbox/bin:$PATH"
for cmd in composer npm chgrp; do
    ln -s /usr/bin/true "$sandbox/bin/$cmd"
done
cat > "$sandbox/bin/php" <<'EOF'
#!/bin/bash
set -eu
if [[ "$2" == storage:link ]]; then
    ln -s "$PWD/storage/app/public" public/storage
    mkdir -p public/build
    echo '{}' >public/build/manifest.json
elif [[ "$2" == migrate && "$FAIL_AT" == migrate ]]; then
    exit 10
fi
EOF
cat > "$sandbox/bin/timeout" <<'EOF'
#!/bin/bash
set -eu
[[ "$(readlink "$LIVE_LINK")" == "$PWD" ]]
touch "$RELEASE_ROOT/activated"
[[ "$FAIL_AT" != smoke ]]
EOF
chmod +x "$sandbox/bin/php" "$sandbox/bin/timeout"
for stage in migrate smoke; do
    if FAIL_AT="$stage" bash deploy/deploy.sh; then
        exit 1
    fi
    test "$(readlink "$LIVE_LINK")" = "$sandbox/previous"
done
test -f "$RELEASE_ROOT/activated"
FAIL_AT=none bash deploy/deploy.sh
test "$(readlink "$LIVE_LINK")" != "$sandbox/previous"
test -f "$LIVE_LINK/artisan"
