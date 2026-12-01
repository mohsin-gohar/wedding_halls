# DEPLOYMENT RUNBOOK

**Branch:** `audit/riwaj-grand-repair-20261126` · **HEAD:** `3e973d9`
**Do not run against production without explicit owner approval.**

---

## 1. Preconditions

| Requirement | Check |
|---|---|
| PHP 8.2+ with extensions | `pdo_mysql, mbstring, exif, pcntl, bcmath, gd, zip, redis` |
| Composer 2 | `composer --version` |
| Node 20+ | `node -v` |
| MySQL 8.0 | `mysql --version` |
| Redis (optional) | `redis-cli ping` |
| Writable dirs | `storage/`, `bootstrap/cache/` |

## 2. Environment

Start from `.env.production.example`. Required:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOUR_DOMAIN
APP_KEY=<32-byte base64>
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=riwaj_grand
DB_USERNAME=riwaj
DB_PASSWORD=<strong>
CACHE_STORE=database
SESSION_DRIVER=database
QUEUE_CONNECTION=database
BOOKING_LOCK_STORE=database
PROOFS_FILESYSTEM_DISK=local
MAIL_MAILER=smtp
```

## 3. Deploy

```bash
cd /var/www/riwaj-grand
git pull --ff-only
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan storage:link      # must succeed; deploy aborts otherwise
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
```

Or, on Hostinger: `php artisan hostinger:setup` (now fails loudly if the symlink fails).

## 4. Verify

```bash
curl -I https://YOUR_DOMAIN/up       # 200
curl -I https://YOUR_DOMAIN/ready    # 200
bash deploy/production-smoke.sh      # HTTPS + headers + protected paths
```

## 5. Rollback

```bash
git revert <bad-commit>      # or: git checkout <known-good> && deploy steps
php artisan migrate:rollback --step=1   # only if the last migration is reversible
php artisan optimize:clear
```

Financial migrations are intentionally irreversible — restore from backup instead.

## 6. Backup / restore

```bash
BACKUP_RETENTION_DAYS=30 AGE_RECIPIENT=... RCLONE_REMOTE=... deploy/backup-docker.sh
# restore into an ISOLATED staging DB:
AGE_IDENTITY=... RESTORE_DB_HOST=... RESTORE_DB_DATABASE=... RESTORE_CONFIRM=... deploy/restore-drill.sh <archive>
```

## 7. Staging/UAT privacy

- Keep staging behind HTTP auth / VPN.
- `php artisan down` for private UAT windows.
- Never expose staging to search engines.