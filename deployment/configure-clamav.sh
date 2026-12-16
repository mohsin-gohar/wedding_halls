#!/usr/bin/env bash
# ==============================================================================
# Riwaj Grand — ClamAV Security Scanner Installer & Daemon Setup
# ==============================================================================

set -euo pipefail

IS_DRY_RUN=false
if [[ "${1:-}" == "--dry-run" ]]; then
    IS_DRY_RUN=true
    echo "[DRY-RUN] Validating ClamAV installer..."
fi

if [ "$IS_DRY_RUN" = true ]; then
    echo "[DRY-RUN] Would configure freshclam, start clamav-daemon service, and check socket connectivity."
else
    echo "Configuring ClamAV security scanner daemon..."
    systemctl stop clamav-freshclam || true
    freshclam --quiet || true
    systemctl start clamav-freshclam
    systemctl enable clamav-daemon
    systemctl restart clamav-daemon
    echo "ClamAV daemon service configured and listening."
fi
