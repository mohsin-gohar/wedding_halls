#!/usr/bin/env bash
# ==============================================================================
# Riwaj Grand — Production Server Preflight Diagnostic Verification
# ==============================================================================

set -euo pipefail

echo "======================================================================"
echo "  Riwaj Grand — Production Server Preflight Diagnostic Check"
echo "======================================================================"

# Check PHP
if command -v php >/dev/null 2>&1; then
    PHP_VER=$(php -r 'echo PHP_VERSION;')
    echo "[PASS] PHP version: $PHP_VER"
else
    echo "[FAIL] PHP is not installed!"
fi

# Check Nginx
if systemctl is-active --quiet nginx; then
    echo "[PASS] Nginx service is running."
else
    echo "[WARN] Nginx service is NOT running!"
fi

# Check Supervisor
if systemctl is-active --quiet supervisor; then
    echo "[PASS] Supervisor service is running."
else
    echo "[WARN] Supervisor service is NOT running!"
fi

# Check ClamAV Daemon
if systemctl is-active --quiet clamav-daemon; then
    echo "[PASS] ClamAV daemon service is running."
else
    echo "[INFO] ClamAV daemon is not active (Application will use mock/fallback)."
fi

# Check Storage Symlink
if [ -L "/var/www/riwajgrand/public/storage" ]; then
    echo "[PASS] Public storage symlink exists."
else
    echo "[WARN] Public storage symlink is missing! Run php artisan storage:link"
fi

echo "======================================================================"
echo "  Preflight Diagnostic Complete!"
echo "======================================================================"
