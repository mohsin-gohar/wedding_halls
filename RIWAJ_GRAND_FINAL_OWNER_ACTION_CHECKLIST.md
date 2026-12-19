# Riwaj Grand — Owner Action Checklist

**Updated:** 2026-12-19

Statuses used: `COMPLETE` · `PARTIAL` · `BLOCKED` · `NOT STARTED` · `NOT VERIFIED` · `OUT OF SCOPE`.

Items are ordered by what unblocks the most. Code changes are tracked in GitHub. This checklist does not establish a live deployment, DNS change, or production database change.

---

## A. Before anything can run in production — owner, required

| # | Action | Status | Detail |
|---|---|---|---|
| A1 | Generate the production application key | **NOT STARTED** | `.env.production` ships `APP_KEY=` deliberately empty. Run `php artisan key:generate` on the server after copying it to `.env`. |
| A2 | Replace the placeholder values in `.env.production` | **NOT STARTED** | `APP_URL=https://your-domain.com`, `ROOT_DOMAIN=your-domain.com`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD` are all still placeholders. |
| A3 | Provision MySQL and migrate | **PARTIAL** | Fresh MySQL migrations passed in [CI #541](https://github.com/mohsin-gohar/wedding_halls/actions/runs/50354430903). Rehearse an existing-site upgrade and rollback only on an isolated copy with the original migration history. |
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
| B5 | Off-host database and file backups | **BLOCKED** | Repository scripts exist for the Docker path. Configure the host and remote storage, then prove a paired database and file restore on isolated staging. |
| B6 | Staging deployment | **BLOCKED** | No deployment was authorized. |
| B7 | Production deployment | **BLOCKED** | No deployment was authorized. `.github/workflows/ci.yml` has its deploy job intentionally disabled (manual only). |

---

## C. External services — BLOCKED (credentials never provided)

| # | Action | Status | Detail |
|---|---|---|---|
| C1 | SMTP credentials for mail delivery | **BLOCKED** | Never supplied; never written into Git or chat. Mail stays inert while unset. |
| C2 | ClamAV daemon | **PARTIAL** | A disposable real daemon passed clean, quarantine, and unavailable checks; TCP and Unix framing are covered by tests. Verify the staging host's daemon access, signature freshness and limits before relying on uploads. |
| C3 | WhatsApp Cloud API credentials | **BLOCKED** | `WHATSAPP_*` intentionally blank → outbound dispatch stays in log/sandbox mode. Inbound webhook route exists and is the only webhook in the app. |
| C4 | External penetration test | **NOT VERIFIED** | No engagement available. |
| C5 | CI green on the exact release | **PARTIAL** | [CI #551](https://github.com/mohsin-gohar/wedding_halls/actions/runs/50495443230) passed for the first four ERP modules. Check the branch head's own static, MySQL, and Playwright runs before release; never reuse a previous commit's result. |

---

## D. Product decisions — owner input needed

| # | Action | Status | Detail |
|---|---|---|---|
| D1 | Category-specific vendor ERP depth | **COMPLETE** for documented scope | The branch supplies fleet and driver dispatch, room inventory, private proof versions, measurement templates, and an internal garment catalog. See the [vendor operations guide](docs/VENDOR_OPERATIONS_MODULES.md) for their limits and pilot verification. |
| D2 | Two unused model/table pairs | **NOT STARTED** | Defer changing the contract/dispatch data model until the desired workflows and any external consumers are confirmed. Do not drop existing tables as release cleanup. |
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
| F1 | Review and merge the release changes | **OUT OF SCOPE** | Changes stay on the release branch until the owner authorizes a merge. This is separate from staging or production deployment. |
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

The release is not live-verified. Keep free-launch settings unchanged. Choose
the hosting model and verify the exact release on isolated staging before
making any production changes.
