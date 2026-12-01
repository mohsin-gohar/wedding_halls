# PHASE 13 — Production Infrastructure & Deployment

**Phase:** 13 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

No deployment was performed and no production data was touched. This phase is
static verification + local, non-destructive fixes.

---

## 1. Files reviewed

| File | Status |
|---|---|
| `Dockerfile` | REVIEWED (full) — multi-stage, non-root, Redis, healthcheck |
| `docker-compose.yml` | REVIEWED (full) — MySQL 8.0, Redis, healthchecks, internal-only DB |
| `docker/entrypoint.sh` | REVIEWED (full) |
| `deploy/deploy.sh` | REVIEWED (full) — **P1-07** |
| `app/Console/Commands/HostingerDeployCommand.php` | REVIEWED (full) — **P1-08** |
| `deploy/production-smoke.sh` | REVIEWED (full) — HTTPS + headers + protected paths |
| `deploy/backup-docker.sh` | REVIEWED — age-encrypted, rclone off-site, checksums |
| `deploy/restore-drill.sh` / `restore-storage-drill.sh` | REVIEWED — staging-only, refuses prod |
| `deploy/supervisor.conf` / `supervisor-riwaj-grand-worker.conf` | REVIEWED — fpm + queue + scheduler |
| `deploy/php-production.ini` | REVIEWED — 64M upload, 256M memory |
| `deploy/nginx.conf` / `nginx-riwaj-grand.conf` / `Caddyfile` | REVIEWED — TLS, HTTP→HTTPS |
| `.env.example` / `.env.production.example` | REVIEWED — prod flags correct |
| `routes/web.php` (health) | REVIEWED — `/up`, `/ready` |
| `HOSTINGER_DEPLOYMENT_GUIDE.md` / `deploy/*.md` | REVIEWED |

---

## 2. Findings

### P1-07 — `deploy.sh` swallowed a failed storage symlink — **CONFIRMED, FIXED**
- **Location:** `deploy/deploy.sh:44`
- **Evidence:** `php artisan storage:link || true` — the `|| true` neutralised the failure, so the deploy continued and printed "Deploy complete" with a broken `public/storage` link.
- **Impact:** silent broken media URLs after deploy; a failed Artisan command could report success.
- **Fix:** removed `|| true`; `set -euo pipefail` now aborts the deploy. `storage:link` is idempotent, so re-runs are safe.

### P1-08 — `hostinger:setup` reported success on symlink failure — **CONFIRMED, FIXED**
- **Location:** `app/Console/Commands/HostingerDeployCommand.php`
- **Evidence:** `Artisan::call('storage:link')` inside `try/catch` — `Artisan::call` returns an **exit code** instead of throwing, so the `catch` never ran; the command then printed the success banner and returned `SUCCESS`.
- **Impact:** the documented Hostinger one-command setup could report "DEPLOYMENT READY" with no storage symlink.
- **Fix:** capture the exit code and verify `file_exists($publicLink)`; return `self::FAILURE` on failure.

### P3-24 — ClamAV not integrated — **DOCUMENTED (gap)**
- **Evidence:** 0 references to `clamav|clamd|AV_SCAN` in `app/`, `config/`, `deploy/`; no env keys.
- **Impact:** uploaded media/documents are not virus-scanned.
- **Action:** recorded as remaining work (requires a ClamAV service + scanning integration).

### P3-25 — `php-fpm` runs as root in `supervisor.conf` — **DOCUMENTED (minor)**
- `user=root` for the `php-fpm` program (queue/scheduler correctly use `www-data`).
- **Action:** note for hardening; changing it requires matching socket permissions.

### Verified correct (no change)

| Control | Evidence |
|---|---|
| Production env flags | `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning` |
| Health endpoints | `/up` (200), `/ready` (200 + storage write check, 503 on failure) |
| HTTPS/TLS | Caddy auto-TLS + nginx 443 + HTTP→HTTPS 301 |
| MySQL | `mysql:8.0`, internal-only, healthcheck, no default password |
| Redis | optional; database drivers are the safe default |
| Queue | supervisor `queue:work --tries=3 --backoff=5 --max-time=3600` |
| Scheduler | supervisor `schedule:work` + cron `schedule:run` documented |
| Backups | age-encrypted DB + storage, rclone off-site, SHA-256, 30-day retention |
| Restore | staging-only drill, refuses production target, requires `RESTORE_CONFIRM` |
| Docker | multi-stage, node 20 assets, php 8.2-fpm, non-root app, healthcheck |
| Uploads | `php-production.ini` 64M/70M, 256M memory; private proofs disk |
| Smoke test | HTTPS enforced, security headers, `.env`/`.git` blocked |

---

## 3. Phase 13 completion

| Criterion | Status |
|---|---|
| Hostinger compatibility | VERIFIED + 2 fixes |
| PHP/extensions | VERIFIED (Dockerfile installs pdo_mysql, mbstring, exif, pcntl, bcmath, gd, zip, redis) |
| MySQL config | VERIFIED (8.0, internal) |
| Prod env documented | VERIFIED |
| APP_DEBUG/APP_ENV | VERIFIED |
| Storage symlink/permissions | **FIXED (P1-07, P1-08)** |
| Queue worker | VERIFIED |
| Scheduler | VERIFIED |
| Redis/fallback | VERIFIED |
| ClamAV | **GAP (P3-24)** |
| HTTPS/TLS | VERIFIED |
| Backup/restore | VERIFIED (scripts + drill) |
| Deployment/rollback runbook | VERIFIED (`deploy/DEPLOYMENT.md`, `PRODUCTION_OPERATIONS.md`) |
| Health/monitoring | VERIFIED (`/up`, `/ready`, uptime-kuma profile) |
| Production logs | VERIFIED (`LOG_CHANNEL=daily`, `LOG_LEVEL=warning`) |
| Deployment performed | **NOT DONE (no approval)** |

**Phase 13 status: COMPLETE WITH DOCUMENTED GAP** — 2 P1 deploy fixes, ClamAV gap recorded, no deployment performed.