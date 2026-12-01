# PHASE 13 — Test Evidence

No production infrastructure was modified or contacted. All checks are static or local.

---

## 1. Static gates

```
$ php -l app/Console/Commands/HostingerDeployCommand.php
No syntax errors detected

$ php vendor/bin/pint --test
{"tool":"pint","result":"passed"}

$ php artisan view:cache
Blade templates cached successfully
```

---

## 2. Deploy-script verification

`deploy/deploy.sh`:
- `set -euo pipefail` present (line 16) → any unhandled failure aborts.
- Only remaining `|| true` is the maintenance-mode `down` (best-effort, intentional).
- `storage:link` no longer guarded → failed symlink aborts.

`deploy/production-smoke.sh`:
- `set -Eeuo pipefail`, HTTPS required, checks `/up`, `/ready`, `/`,
  HTTP→HTTPS 301/308, blocks `/.env`, `/.git/config`, `/composer.json`,
  requires HSTS, X-Content-Type-Options, X-Frame-Options, CSP.

---

## 3. Local runtime evidence (development, not production)

```
$ php artisan about
Laravel v12.72.0 · PHP 8.2.12
Environment: local · Debug: ENABLED (dev only)
Cache: database · Session: database · Queue: database

$ php artisan route:list
Showing [121] routes

$ php artisan view:cache
Blade templates cached successfully
```

Health route behaviour verified in code: `/ready` returns 200 when the storage
write succeeds and 503 `{"status":"not_ready"}` otherwise.

---

## 4. Configuration audit (no secrets printed)

| Key | Production example |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `LOG_LEVEL` | `warning` |
| `CACHE_STORE` | `database` (Redis optional) |
| `SESSION_DRIVER` | `database` (Redis optional) |
| `QUEUE_CONNECTION` | `database` (Redis optional) |
| `BOOKING_LOCK_STORE` | `database` (shared, fail-closed) |
| `PROOFS_FILESYSTEM_DISK` | `local` (private) |
| `MAIL_MAILER` | `smtp` (requires real credentials) |

Compose overrides to `redis` for cache/session/queue/lock when Redis is present.

---

## 5. Not executed (honest)

| Check | Reason |
|---|---|
| Real deployment | no approval / no production access |
| TLS issuance | requires a real domain |
| Backup/restore drill | requires `AGE_*` + `RCLONE_*` + staging host |
| Load/stress test | no infrastructure |
| ClamAV scan | not integrated (P3-24) |
| External pentest | out of scope |

---

## 6. Summary

| Gate | Result |
|---|---|
| PHP lint | PASS |
| Pint | PASS |
| Blade compile | PASS |
| Deploy script failure propagation | **FIXED (P1-07, P1-08)** |
| Prod env flags | VERIFIED |
| Backup/restore scripts | PRESENT (not executed) |
| ClamAV | GAP (documented) |
| Deployment performed | NO |