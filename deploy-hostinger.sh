#!/usr/bin/env bash
# Run only in the intended Hostinger deployment checkout. Use --dry-run first.
set -euo pipefail

preview=false
arguments=()
for argument in "$@"; do
    case "$argument" in
        --dry-run) preview=true ;;
        --skip-migrate) arguments+=(--skip-migrate) ;;
        *)
            printf 'Usage: %s [--dry-run] [--skip-migrate]\n' "$0" >&2
            exit 2
            ;;
    esac
done

if [[ "$preview" == true ]]; then
    exec php artisan hostinger:setup --dry-run "${arguments[@]}"
fi

echo "Enabling maintenance mode..."
php artisan down

trap 'echo "Application setup stopped. Inspect the failure and use the rollback procedure before taking the application out of maintenance." >&2' ERR

echo "Installing locked production dependencies..."
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

echo "Running Hostinger application setup..."
php artisan hostinger:setup "${arguments[@]}"

echo "Disabling maintenance mode..."
php artisan up

echo "Hostinger setup finished. Verify the site and integrations separately."
