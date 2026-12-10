# OPENCODE_PRODUCTION_READINESS

**Repository configuration vs real hosting** · Branch `audit/riwaj-grand-completion` · HEAD `e332a2d` · Date 2026-12-10
**No production access, no deployment, no production database change was performed.**

Legend: **READY (repo)** = configured and verified in the repository · **OWNER** = requires real host/credentials · **BLOCKED** = cannot verify here

## 1. Domain, DNS, TLS
- **BLOCKED**: `riwajgrand.com` not owned (earlier DNS NXDOMAIN); no staging/production URL.
- **READY (repo)**: `config/platform.php` `root_domain`; `ForceHttps` middleware honors `FORCE_HTTPS`; trusted proxies configurable (`TRUSTED_PROXIES`).
- **OWNER**: register/point domain, issue TLS certificate, set `APP_URL=https://…`, `FORCE_HTTPS=true`.

## 2. Database and application configuration
- **READY (repo)**: MySQL 8 only (`DB_CONNECTION=mysql`); `.env.example` / `.env.production.example` document all keys; `APP_KEY` generation; `Asia/Karachi` timezone; PKR currency.
- **VERIFIED locally**: MySQL 8.4.9; `migrate:fresh --seed` on isolated `riwaj_grand_test`; restore drill `riwaj_grand_dev → riwaj_restore_drill` (80 tables, key row counts identical, drill DB dropped).
- **OWNER**: production DB credentials (secrets only in host env), `APP_ENV=production`, `APP_DEBUG=false`, unique `APP_KEY`.

## 3. Queue workers and scheduler
- **READY (repo)**: `QUEUE_CONNECTION` configurable; `routes/console.php` schedules `CheckSubscriptionExpiry` (daily) and `ExpireBookingHolds`.
- **OWNER**: run `php artisan queue:work` under a supervisor; cron `* * * * * php artisan schedule:run`.

## 4. SMTP and notification delivery
- **PARTIAL (repo)**: mail templates and `mail:diagnose` command exist; `MAIL_MAILER=log` locally.
- **OWNER**: real SMTP credentials; send a test notification; verify WhatsApp separately (`WHATSAPP_*` + webhook).

## 5. Redis or database fallbacks
- **READY (repo)**: database cache/queue/session fallbacks work; `BOOKING_LOCK_STORE` must be shared across instances (database or redis).
- **OWNER**: provision Redis for production scale; verify lock store is shared.

## 6. Backups and isolated restore drills
- **VERIFIED locally**: one restore drill (see §2). **BLOCKED**: off-site/automated backup on the real host.
- **OWNER**: backup automation, off-site storage, retention, periodic restore drills.

## 7. Monitoring and uptime
- **READY (repo)**: dependency-free webhook reporter (`ErrorReporter`, `config/monitoring.php`), `deploy/uptime-check.sh`, `/up` + `/ready` endpoints.
- **OWNER**: webhook channel, alert routing, uptime monitor.

## 8. File scanning
- **BLOCKED**: ClamAV absent; no scanning hook provisioned.
- **OWNER**: ClamAV daemon + integration before accepting production uploads; private disk for payment proofs (`PROOFS_FILESYSTEM_DISK=local`).

## 9. Docker / VPS / shared-host compatibility
- **PARTIAL**: `Dockerfile`/`docker-compose.yml` present; Docker CLI absent → **not verified**.
- Shared hosting (hPanel) guidance in `deploy/*.md`; document root `public`; PHP 8.2+ required.

## 10. Security, load and browser testing
- **VERIFIED locally**: security/isolation/finance suites green; full suite shards 767 passed / 3 skipped / 0 failed (before this task's repairs; affected suites re-verified after).
- **BLOCKED**: external penetration test, external load test, Lighthouse (not installed), Firefox/WebKit.
- **OWNER**: authorize external security and load testing.

## 11. Rollback procedures
- **READY (repo)**: additive migrations with no-op `down()`; no destructive migrations; docs `deploy/PRODUCTION_OPERATIONS.md`.
- **OWNER**: documented rollback rehearsal on staging (restore backup, redeploy previous release, restart workers).

## 12. Required production environment variables (names only — no secret values)
`APP_NAME, APP_ENV=production, APP_DEBUG=false, APP_URL, APP_KEY, APP_TIMEZONE=Asia/Karachi`
`DB_CONNECTION=mysql, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD`
`SESSION_DRIVER, SESSION_SECURE_COOKIE=true, SESSION_ENCRYPT=true, CACHE_STORE, QUEUE_CONNECTION, BOOKING_LOCK_STORE`
`REDIS_HOST, REDIS_PORT, REDIS_PASSWORD`
`MAIL_MAILER, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS`
`WHATSAPP_VERIFY_TOKEN, WHATSAPP_APP_SECRET, WHATSAPP_ACCESS_TOKEN, WHATSAPP_PHONE_NUMBER_ID, WHATSAPP_API_VERSION`
`MONITORING_ENABLED, MONITORING_WEBHOOK_URL, MONITORING_WEBHOOK_SECRET, MONITORING_SERVICE, APP_RELEASE`
`BILLING_ENABLED, KITCHEN_MODULE_ENABLED, WHITE_LABEL_ENABLED, ROOT_DOMAIN, FREE_ACCESS_DAYS, VENDOR_REGISTRATION_OPEN`
`FORCE_HTTPS=true, SECURITY_HEADERS_CSP=true, CORS_ALLOWED_ORIGINS, TRUSTED_PROXIES`
Secrets must be entered only in the host panel, never committed.

## 13. hPanel settings (owner)
- PHP 8.2+ runtime, document root `public`, OPcache, upload/post limits, memory limit.
- SSL/TLS + HSTS at the proxy; trusted proxies match the host.
- Cron `schedule:run`; queue worker supervisor; Redis service.
- MySQL 8 database + user + backups + timezone.
- SMTP + WhatsApp webhook URLs; monitoring webhook.
- Release steps: `migrate --force` → `config:cache` → `route:cache` → `view:cache` → build assets → restart workers.

## 14. Launch checklist
- [ ] Domain/DNS/TLS live; `APP_URL` correct
- [ ] Production `.env` complete (no secrets in repo)
- [ ] MySQL 8 + backups + restore drill
- [ ] Redis + queue workers + scheduler
- [ ] SMTP verified (`mail:diagnose --send=…`) + WhatsApp webhook signed
- [ ] Monitoring + uptime alerts verified
- [ ] ClamAV scanning for uploads
- [ ] `BILLING_ENABLED` decision + real prices/commission approved
- [ ] Legal review completed
- [ ] External pentest + load test
- [ ] Staging UAT + rollback rehearsal
- [ ] Owner authorization to deploy

## 15. Verdict
**Repository-side configuration: largely READY. Real hosting: NOT VERIFIED.** Production readiness requires owner infrastructure, approvals and deployment authorization. This document does not claim external services work merely because configuration files exist.
