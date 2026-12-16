#!/usr/bin/env bash
# ==============================================================================
# Riwaj Grand — Supervisor Queue Worker Installer
# ==============================================================================

set -euo pipefail

IS_DRY_RUN=false
if [[ "${1:-}" == "--dry-run" ]]; then
    IS_DRY_RUN=true
    echo "[DRY-RUN] Validating Supervisor installer..."
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CONF_SRC="$SCRIPT_DIR/supervisor/riwaj-worker.conf"
CONF_DEST="/etc/supervisor/conf.d/riwaj-worker.conf"

if [ "$IS_DRY_RUN" = true ]; then
    echo "[DRY-RUN] Would copy $CONF_SRC to $CONF_DEST and rerun supervisorctl reread && supervisorctl update"
else
    echo "Installing Supervisor worker configuration..."
    cp "$CONF_SRC" "$CONF_DEST"
    supervisorctl reread
    supervisorctl update
    supervisorctl status riwaj-worker:*
    echo "Supervisor worker daemon configured and active."
fi
