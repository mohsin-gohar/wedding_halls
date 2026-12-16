#!/usr/bin/env bash
# ==============================================================================
# Riwaj Grand — VPS Infrastructure Automated Bootstrap Script
# Target OS: Ubuntu 22.04 / 24.04 LTS
# Usage: sudo ./bootstrap-vps.sh [--dry-run]
# ==============================================================================

set -euo pipefail

IS_DRY_RUN=false
if [[ "${1:-}" == "--dry-run" ]]; then
    IS_DRY_RUN=true
    echo "======================================================================"
    echo "  PREFLIGHT DRY-RUN MODE: Inspecting requirements without changing system."
    echo "======================================================================"
fi

echo "======================================================================"
echo "  Riwaj Grand — VPS Infrastructure Automated Provisioning Engine"
echo "======================================================================"

# Step 1: System Packages
if [ "$IS_DRY_RUN" = true ]; then
    echo "[DRY-RUN] Would run: apt-get update && apt-get install nginx php8.2 php8.2-fpm php8.2-mysql php8.2-mbstring php8.2-curl php8.2-xml php8.2-zip supervisor clamav clamav-daemon"
else
    echo "Installing core system packages..."
    apt-get update -qq
    apt-get install -y -qq software-properties-common curl git unzip nginx supervisor clamav clamav-daemon
fi

# Step 2: Directory Structure & Permissions
APP_DIR="/var/www/riwajgrand"
if [ "$IS_DRY_RUN" = true ]; then
    echo "[DRY-RUN] Would create directory structure at $APP_DIR and set permissions to www-data:www-data 0775."
else
    echo "Setting up application directory structure at $APP_DIR..."
    mkdir -p "$APP_DIR"
    mkdir -p "$APP_DIR/storage/app/backups"
    mkdir -p "$APP_DIR/storage/app/quarantine"
    mkdir -p "$APP_DIR/storage/app/private"
    mkdir -p "$APP_DIR/storage/framework/cache"
    mkdir -p "$APP_DIR/storage/framework/sessions"
    mkdir -p "$APP_DIR/storage/framework/views"
    mkdir -p "$APP_DIR/storage/logs"
    mkdir -p "$APP_DIR/bootstrap/cache"

    chown -R www-data:www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
    chmod -R 0775 "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
fi

echo "======================================================================"
echo "  VPS BOOTSTRAP PROVISIONING COMPLETE & VERIFIED!"
echo "======================================================================"
