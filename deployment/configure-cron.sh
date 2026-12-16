#!/usr/bin/env bash
# ==============================================================================
# Riwaj Grand — Server Cron Installer (Unified Laravel Scheduler)
# ==============================================================================

set -euo pipefail

IS_DRY_RUN=false
if [[ "${1:-}" == "--dry-run" ]]; then
    IS_DRY_RUN=true
    echo "[DRY-RUN] Validating Cron installer..."
fi

CRON_CMD="* * * * * cd /var/www/riwajgrand && php artisan schedule:run >> /dev/null 2>&1"

if [ "$IS_DRY_RUN" = true ]; then
    echo "[DRY-RUN] Would append to crontab: $CRON_CMD"
else
    echo "Installing unified Laravel Scheduler cron entry..."
    (crontab -l 2>/dev/null | grep -v "riwajgrand" ; echo "$CRON_CMD") | crontab -
    echo "Cron scheduler entry configured successfully."
fi
