# Riwaj Grand — Staging Readiness

**Date:** 2026-12-17
**Branch:** `fix/riwaj-grand-remaining-completion-20261210` · **HEAD:** `84fccee`
**Verdict: PARTIAL — code is staging-ready; deployment is BLOCKED on owner infrastructure.**

No deployment, no DNS change and no production database change was performed. Nothing
in this report implies a live environment exists.

---

## 1. Readiness matrix

| Area | Status | Evidence |
|---|---|---|
| Application code | COMPLETE | 553 first-party PHP files lint clean; Pint whole-project passes |
| Automated test suite (MySQL 8) | COMPLETE | 919 tests, 7362 assertions, 0 failures, 0 errors, **0 skipped** — `RIWAJ_GRAND_FINAL_MYSQL_VERIFICATION.md` |
| Automated test suite (SQLite) | COMPLETE | see `RIWAJ_GRAND_FINAL_TEST_EVIDENCE.md` |
| Browser QA (Playwright) | COMPLETE | 8/8 passed in 8.8 min — public crawl, 10-width overflow, RBAC guest denial, 3 persona logins, cross-portal denial, 7-viewport responsive proof |
| Frontend production build | COMPLETE | `npm run build` (Vite 6.4.6) succeeds |
| Dependency security | COMPLETE | `composer audit --locked` → **0 advisories**; `npm audit` → **0 vulnerabilities** |
| Free-launch financial policy in config | COMPLETE | `BILLING_ENABLED=false`, `REFERRAL_REWARDS_ENABLED=false`, `SUBSCRIPTION_PRORATION_ENABLED=false`, `COMMISSION_WITHHOLDING_ENABLED=false` (+ rate/cap/threshold/hold all `0`) explicit in `.env.production` and both example files |
| Payment gateways | COMPLETE | No gateway SDK in `composer.json`, no gateway route/webhook anywhere; `CashOnlyPayments` rejects every non-`CASH` method for new records |
| Encrypted backup + restore drill | COMPLETE | AES-256-CBC + HMAC-SHA256, SHA-256 sidecar, row-count manifest; real restore into `riwaj_grand_dr_test` → `RESTORE VERIFIED`, 94 tables, 0 differences |
| Deployment artefacts | COMPLETE | `Dockerfile`, `docker-compose.yml`, `deploy/` (nginx, Caddy, php-production.ini, smoke tests, restore-drill.sh, PRODUCTION_CHECKLIST.md), `deployment/` (VPS bootstrap, nginx, supervisor, cron, ClamAV, verify-server.sh), `deploy-hostinger.sh`, 2 runbooks |
| CI pipeline definition | COMPLETE | `.github/workflows/ci.yml`: lint → Pint → `composer audit` → `npm audit` → `npm run build` → `docker compose config` → **MySQL 8 test suite** → route integrity → framework cacheability → **Playwright browser QA** → deploy job deliberately disabled (manual only) |
| CI run green on hosted runner | NOT VERIFIED | Requires GitHub access; no run was triggered or inspected from this workstation |
| `.env.production` values | PARTIAL | Structure complete; `APP_KEY` empty, `APP_URL`, `ROOT_DOMAIN`, `DB_*`, `MAIL_*` still placeholders — owner must fill |
| SMTP delivery | BLOCKED | No SMTP credentials available |
| ClamAV daemon | BLOCKED | No `clamd` on this workstation (rule/EICAR/quarantine logic covered by tests) |
| WhatsApp Cloud API | BLOCKED | `WHATSAPP_*` intentionally blank → log/sandbox mode |
| VPS / DNS / SSL | BLOCKED | No infrastructure access granted |
| Staging deployment | BLOCKED | No authorization to deploy |
| Production deployment | BLOCKED | No authorization to deploy |

---

## 2. Runtime configuration already correct for production

`.env.production` ships with:

```text
APP_ENV=production
APP_DEBUG=false
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
FORCE_HTTPS=true
SECURITY_HEADERS_CSP=true
CACHE_STORE=database        # shared-hosting safe; no file/array/sync mutexes
BOOKING_LOCK_STORE=database
SESSION_DRIVER=database
QUEUE_CONNECTION=database
LOG_CHANNEL=daily
BCRYPT_ROUNDS=12
```

Code-side middleware present: `SecurityHeaders`, `ForceHttps`, `EnsureSuperAdmin`,
`EnsureTenantStaff`, `EnsurePortalRole`, `RequirePortalPermission`, `EnsureActiveAccount`,
`EnsureSubscriptionActive`, `TwoFactorAuth`, `AuthenticateApiToken`.

`config/app.php` defaults `debug` to `false`, so an unset `APP_DEBUG` cannot leak stack
traces.

### Scheduled work (all non-financial)

```text
Schedule::command(CheckSubscriptionExpiry::class)->daily();
Schedule::command(ExpireBookingHolds::class)->hourly();
Schedule::command('backup:database --encrypt')->dailyAt('02:00')->onOneServer();
```

There is **no** scheduled commission, payout, charge, reward or settlement job, no
`app/Jobs` directory, and no gateway command among the 143 registered artisan commands.

---

## 3. What must happen before staging can be declared ready

Owner-side only — none of it is code work:

1. Provision MySQL 8 and run `php artisan migrate --force` (94 migrations).
2. `php artisan key:generate` — `.env.production` intentionally ships without an `APP_KEY`.
3. Fill `APP_URL`, `ROOT_DOMAIN`, `DB_*`, `MAIL_*` placeholders.
4. Grant the application user `ALL` on both `riwaj_grand_test` **and** `riwaj_grand_dr_test`
   so the daily backup and the DR drill can run (see `RIWAJ_GRAND_FINAL_MYSQL_VERIFICATION.md` §1).
5. Configure the scheduler/cron per `deployment/configure-cron.sh`.
6. Point DNS + TLS at the host; confirm `FORCE_HTTPS` behaviour end to end.
7. Optionally supply SMTP and WhatsApp credentials — both stay safely inert while blank.

---

## Verdict

**STAGING READINESS: PARTIAL.**

The application, its tests, its security posture, its free-launch financial policy and
its full deployment toolchain are **COMPLETE** and verified locally — including a real
MySQL 8 suite with zero skips and a real restore drill. What is **BLOCKED** is the
deployment itself: DNS, TLS, SMTP, ClamAV, WhatsApp credentials and hosting access are
owner resources that were never made available, and no deployment was authorized.
