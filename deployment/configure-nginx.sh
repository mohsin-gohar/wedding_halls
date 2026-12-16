#!/usr/bin/env bash
# ==============================================================================
# Riwaj Grand — Nginx Configuration Installer
# ==============================================================================

set -euo pipefail

IS_DRY_RUN=false
if [[ "${1:-}" == "--dry-run" ]]; then
    IS_DRY_RUN=true
    echo "[DRY-RUN] Validating Nginx installer..."
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CONF_SRC="$SCRIPT_DIR/nginx/riwaj-grand.conf"
CONF_DEST="/etc/nginx/sites-available/riwaj-grand.conf"
LINK_DEST="/etc/nginx/sites-enabled/riwaj-grand.conf"

if [ "$IS_DRY_RUN" = true ]; then
    echo "[DRY-RUN] Would copy $CONF_SRC to $CONF_DEST and symlink to $LINK_DEST"
else
    echo "Installing Nginx configuration..."
    cp "$CONF_SRC" "$CONF_DEST"
    ln -sf "$CONF_DEST" "$LINK_DEST"
    nginx -t
    systemctl reload nginx
    echo "Nginx configuration reloaded successfully."
fi
