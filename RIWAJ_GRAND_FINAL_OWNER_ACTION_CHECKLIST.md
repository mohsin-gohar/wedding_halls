# Riwaj Grand — Owner Action Checklist

**Date:** 2026-12-17
**Branch:** `fix/riwaj-grand-remaining-completion-20261210` · **HEAD:** `84fccee`

Statuses used: `COMPLETE` · `PARTIAL` · `BLOCKED` · `NOT STARTED` · `NOT VERIFIED` · `OUT OF SCOPE`.

Items are ordered by what unblocks the most. **Nothing below has been done on your
behalf** — no commit, no push, no deploy, no DNS or production database change.

---

## A. Before anything can run in production — owner, required

| # | Action | Status | Detail |
|---|---|---|---|
| A1 | Generate the production application key | **NOT STARTED** | `.env.production` ships `APP_KEY=` deliberately empty. Run `php artisan key:generate` on the server after copying it to `.env`. |
| A2 | Replace the placeholder values in `.env.production` | **NOT STARTED** | `APP_URL=https://your-domain.com`, `ROOT_DOMAIN=your-domain.com`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD` are all still placeholders. |
| A3 | Provision MySQL 8 and migrate | **PARTIAL** | Fully done **locally** on an isolated MySQL 8.4.9 (94 tables, 94 migrations, exit 0). Not done on any real host. |
| A4 | Grant the app user rights on the DR drill database | **NOT STARTED** | `GRANT ALL PRIVILEGES ON riwaj_grand_dr_test.* TO '<dbuser>'@'<host>';` — without it `backup:restore-test` fails with `1044 Access denied`. Verified necessary this cycle. |
| A5 | Set `APP_DEBUG=false` and confirm `APP_ENV=production` | **COMPLETE** | Already correct in `.env.production`; `config/app.php` also defaults `debug` to `false`. |
| A6 | Configure the scheduler/cron | **NOT STARTED** | `deployment/configure-cron.sh` exists. Runs only: `subscriptions:check-expiry` (daily), `bookings:expire-holds` (hourly), `backup:database --encrypt` (daily 02:00, `onOneServer`). |
| A7 | Start the queue worker if used | **NOT STARTED** | `deployment/supervisor/riwaj-worker.conf` provided; `QUEUE_CONNECTION=database`. |

---

## B. Infrastructure — BLOCKED (resources not made available)

| # | Action | Status | Detail |
|---|---|---|---|
| B1 | VPS / hosting provisioning | **BLOCKED** | No server access was granted. |
| B2 | DNS records for the production domain | **BLOCKED** | Explicitly out of bounds this cycle. |
| B3 | TLS certificate + `FORCE_HTTPS` end-to-end check | **BLOCKED** | Depends on B1/B2. |
| B4 | Web server config | **PARTIAL** | Artefacts ready: `deploy/nginx-riwaj-grand.conf`, `deploy/nginx.conf`, `deploy/Caddyfile`, `deployment/nginx/riwaj-grand.conf`, `deploy/php-production.ini`. Not applied anywhere. |
| B5 | Off-host / off-machine backup storage | **BLOCKED** | Encrypted backups currently land in `storage/app/backups` (`.htaccess` + `index.html` protected). Retention pruning works; off-site copy does not exist. |
| B6 | Staging deployment | **BLOCKED** | No deployment was authorized. |
| B7 | Production deployment | **BLOCKED** | No deployment was authorized. `.github/workflows/ci.yml` has its deploy job intentionally disabled (manual only). |

---

## C. External services — BLOCKED (credentials never provided)

| # | Action | Status | Detail |
|---|---|---|---|
| C1 | SMTP credentials for mail delivery | **BLOCKED** | Never supplied; never written into Git or chat. Mail stays inert while unset. |
| C2 | ClamAV daemon (`clamd`) | **BLOCKED** | `deployment/configure-clamav.sh` is provided. Fail-closed scanning, EICAR detection and quarantine are covered by tests; the daemon itself was never available locally. |
| C3 | WhatsApp Cloud API credentials | **BLOCKED** | `WHATSAPP_*` intentionally blank → outbound dispatch stays in log/sandbox mode. Inbound webhook route exists and is the only webhook in the app. |
| C4 | External penetration test | **NOT VERIFIED** | No engagement available. |
| C5 | CI green on the hosted runner | **NOT VERIFIED** | `.github/workflows/ci.yml` is complete (lint, Pint, `composer audit`, `npm audit`, build, `docker compose config`, MySQL 8 suite, route integrity, cacheability, Playwright) but no run was triggered or inspected from this workstation. |

---

## D. Product decisions — owner input needed

| # | Action | Status | Detail |
|---|---|---|---|
| D1 | Category-specific vendor ERP depth | **NOT STARTED** | All 13 non-hall categories have distinct stages/labels/deliverables and a working engine, but no category-specific records (fleet dispatch, rental issuance/inspection, room check-in, print proofs, garment fittings, rehearsals). Needs a one-page spec per category — see `RIWAJ_GRAND_FINAL_REMAINING_DEFECTS.md` §1. |
| D2 | Two unused model/table pairs | **NOT STARTED** | `DigitalContract`/`digital_contracts` and `DispatchLog`/`dispatch_logs` have migrations but zero application references. Either wire them up or schedule a drop migration. |
| D3 | Authorise monetization (or keep free forever) | **NOT STARTED** | Free-launch is the shipped, verified default. Enabling billing is an explicit owner decision — see section E. |

---

## E. Free-launch policy — keep as-is unless you decide otherwise

| # | Action | Status | Detail |
|---|---|---|---|
| E1 | `BILLING_ENABLED=false` | **COMPLETE** | Set in `.env.production`, `.env.example`, `.env.production.example`; `config/platform.php` defaults `false`. |
| E2 | `REFERRAL_REWARDS_ENABLED=false` | **COMPLETE** | Set everywhere; `config/referral.php` defaults `false`. |
| E3 | `SUBSCRIPTION_PRORATION_ENABLED=false` | **COMPLETE** | Set everywhere; `config/subscription.php` defaults `false`. |
| E4 | `COMMISSION_WITHHOLDING_ENABLED=false` + rate/cap/threshold/hold = `0` | **COMPLETE** | Added explicitly to `.env.production` this cycle (previously relied on config defaults). |
| E5 | No payment gateways anywhere | **COMPLETE** | No SDK in `composer.json`, no gateway route/webhook, no gateway artisan command, no `app/Jobs`. |
| E6 | Commission resolves to `0.00` while billing is off | **COMPLETE** | Fixed this cycle in `CommissionRateService::forTenant()` and `ServiceBookingService::calculateFinancials()`; pinned by `FreeLaunchNoCommissionPolicyTest` (6 tests). |

> **Do not flip any flag in section E without a deliberate, documented decision.** The
> code and tests will keep enforcing the free-launch behaviour until you do.

---

## F. Repository housekeeping

| # | Action | Status | Detail |
|---|---|---|---|
| F1 | Review and commit the work in this cycle | **NOT STARTED** | **No commit or push was made.** Worktree has 23 modified files, 12 untracked code/test files and the `RIWAJ_GRAND_FINAL_*` reports. Branch `fix/riwaj-grand-remaining-completion-20261210`, HEAD `84fccee`. |
| F2 | Review `composer.lock` changes from the security update | **NOT STARTED** | `composer update --with-all-dependencies` moved Laravel 12.75.0 → 12.77.0, PHPUnit → 11.5.58, Livewire → 4.4.13 and cleared 36 advisories. Only `composer.lock` changed; no constraint was loosened. |
| F3 | Remove ephemeral local artefacts | **NOT STARTED** | `database/e2e.sqlite`, `storage/app/backups/*.enc` + `.rows.json`, `%TEMP%\opencode\mysql84-riwaj`, `test-results/`, `storage/logs/*`. All are gitignored or untracked; none are secrets. |
| F4 | Rotate any credential that ever touched this machine | **OUT OF SCOPE** | No real credential was entered. Local MySQL root uses an empty password **in the throwaway temp datadir only** — that instance should simply be deleted. |

---

## Quick command reference

```text
# tests
vendor/bin/phpunit -c phpunit.sqlite.xml --no-coverage          # portable (SQLite)
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 ... \
  vendor/bin/phpunit -c phpunit.xml --no-coverage               # MySQL 8

# quality
vendor/bin/pint --test
composer audit --locked
npm audit
npm run build

# backup / DR
php artisan backup:database --encrypt
php artisan backup:restore-test --force-dr-test-db
```

---

## Verdict

**OWNER ACTION CHECKLIST: PARTIAL.**

Everything the codebase can do by itself is **COMPLETE** and verified. Every remaining
item requires an owner resource — a server, a domain, credentials, a business
specification, or an explicit authorization to deploy or to commit.
