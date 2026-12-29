#!/usr/bin/env bash
# Run from a reviewed checkout. The web root must point at the release symlink.
set -Eeuo pipefail
umask 022
root="${RELEASE_ROOT:-/var/www/riwaj-releases}"
live="${LIVE_LINK:-/var/www/riwaj-grand}"
source_dir="$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
revision="$(git -C "$source_dir" rev-parse --verify 'HEAD^{commit}')"
: "${APP_URL:?Set APP_URL to the canonical HTTPS origin}"
[[ "$APP_URL" == https://* && "$root" == /* && "$live" == /* ]]
[[ -f "$root/shared/.env" && -d "$root/shared/storage" ]]
if [[ -e "$live" && ! -L "$live" ]]; then
    echo "Refusing to replace a directory. See DEPLOYMENT.md for migration." >&2
    exit 1
fi
exec 9>"$root/.deploy.lock"
flock -n 9 || exit 1
previous=""
if [[ -L "$live" ]]; then
    previous="$(readlink -e "$live")"
    test -f "$previous/artisan"
fi
release="$(mktemp -d "$root/release-${revision:0:12}.XXXXXXXX")"
chmod 755 "$release"
activate() {
    ln -s "$1" "$live.next.$$"
    mv -Tf "$live.next.$$" "$live"
}
recover() {
    code=$?
    trap - EXIT
    if [[ "$code" != 0 ]]; then
        echo "Deployment failed for $release. Check migration state before retry." >&2
        if [[ -n "$previous" && "$(readlink "$live" || true)" == "$release" ]]; then
            activate "$previous"
            (cd "$previous" && php artisan queue:restart) || echo "Restart workers manually" >&2
            echo "Restored $previous. Database changes retained." >&2
        elif [[ -z "$previous" && "$(readlink "$live" || true)" == "$release" ]]; then
            unlink "$live"
        fi
    fi
    exit "$code"
}
trap recover EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
git -C "$source_dir" archive "$revision" | tar -x -C "$release" --anchored --exclude=storage
cd "$release"
ln -s "$root/shared/.env" .env
ln -sT "$root/shared/storage" storage
mkdir -p storage/app/public storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache
composer install --optimize-autoloader --no-dev --no-interaction --prefer-dist
composer audit --locked --no-dev
npm ci --include=dev
npm audit --audit-level=high
npm run build
php artisan storage:link
test -d public/storage
test -s public/build/manifest.json
php artisan config:cache
php artisan route:cache
php artisan event:cache
php artisan view:cache
chgrp -R www-data bootstrap/cache
chmod -R g+rwX bootstrap/cache
# Only backwards-compatible migrations may run while the old release is live.
php artisan migrate --force
activate "$release"
php artisan queue:restart
timeout 120 bash deploy/production-smoke.sh
echo "Verified release $revision. Previous release: ${previous:-none}"
