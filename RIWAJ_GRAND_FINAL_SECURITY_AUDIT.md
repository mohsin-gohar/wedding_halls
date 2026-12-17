# RIWAJ GRAND — FINAL SECURITY AUDIT

**Date:** 2026-12-17
**Branch:** `fix/riwaj-grand-remaining-completion-20261210`
**HEAD:** `84fccee` (all work in this audit is uncommitted, as required)
**Evidence run:** local workstation, PHP 8.2.12, MySQL 8.4.9 (isolated), Chromium via Playwright

---

## 1. Audit summary

| Area | Status | Evidence |
|------|--------|----------|
| Dependency vulnerabilities (PHP) | COMPLETE | `composer audit --locked`: **0 advisories** after remediation (was 36) |
| Dependency vulnerabilities (JS) | COMPLETE | `npm audit`: **0 vulnerabilities** |
| SQL injection | COMPLETE | Eloquent parameterised bindings; `information_schema` queries use bound parameters |
| XSS | COMPLETE | Blade escaping, CSP in `SecurityHeaders`, no unescaped output found |
| CSRF | COMPLETE | Laravel CSRF middleware; only documented webhook/API exemptions |
| IDOR / cross-tenant access | COMPLETE | Tenant-scoped queries + `EnsureTenantStaff`; RBAC proven in browser (Playwright) |
| Broken access control (browser) | COMPLETE | Playwright: 31 protected routes deny guests; customer denied tenant routes; 3 personas login |
| Rate limiting | COMPLETE | `public-pages`, `public-availability`, `reload-protection` limiters asserted by tests |
| Session security | COMPLETE | `SESSION_ENCRYPT`, `SESSION_SECURE_COOKIE`, `same_site=lax`, DB sessions |
| Backup integrity / tamper detection | COMPLETE | Encrypt-then-MAC (AES-256-CBC + HMAC-SHA256) + SHA-256 sidecar; DR drill verified on MySQL |
| Malware upload scanning | PARTIAL | Fail-closed `ClamAvClean` + EICAR + quarantine verified in code/tests; **real ClamAV daemon BLOCKED** |
| Payment gateways / stored credentials | COMPLETE | No gateway SDK, route or webhook exists; cash-only enforced for new records |
| Secret leakage in repository | COMPLETE | `.env`, `.env.production` gitignored; no tracked key/credential files; `.env.example` placeholders only |
| Free-launch financial gates | COMPLETE | Billing/referral/withholding/proration default OFF; new regression suite pins commission = 0 |
| External penetration test | NOT VERIFIED | No external engagement available |
| SMTP credential handling | BLOCKED | No SMTP credentials available (never entered into Git or chat) |
| WAF / infrastructure perimeter | NOT STARTED | No VPS/DNS access |

---

## 2. Dependency remediation (this cycle)

Initial `composer audit --locked` (2026-12-17, evidence: `storage/logs/composer-audit-20261217.txt`):

| Severity | Count |
|----------|-------|
| high | 8 |
| medium | 24 |
| low | 4 |
| **total** | **36 advisories across 11 packages** |

High-severity items included `symfony/http-foundation` (CVE-2026-149628, CVE-2026-151726, CVE-2026-149603), `symfony/http-kernel` (CVE-2026-149617), `symfony/mime` (CVE-2026-149606/149604/149605) and `guzzlehttp/guzzle` (GHSA-jxpx-53gf-mvvw).

Remediation performed with a targeted, constraint-respecting update:

```text
composer update --with-all-dependencies symfony/http-foundation symfony/http-kernel
  symfony/mime symfony/routing symfony/error-handler symfony/mailer laravel/framework
  livewire/livewire guzzlehttp/guzzle masterminds/html5 laravel/pint phpunit/phpunit
```

Result:

- `composer audit --locked` → **No security vulnerability advisories found (exit 0)**
- `laravel/framework` 12.75.0 → **12.77.0**; `livewire/livewire` → 4.4.13; `phpunit/phpunit` → 11.5.58
- `composer validate` → `./composer.json is valid`
- Only `composer.lock` changed (uncommitted); no constraint was loosened
- `npm audit` → **0 vulnerabilities**

The updated dependency set is re-verified by the full test suites (see `RIWAJ_GRAND_FINAL_TEST_EVIDENCE.md`).

---

## 3. Application-level findings

### SQL injection — COMPLETE
All persistence goes through Eloquent/query builder with bound parameters. The only dynamic SQL is in migrations, driver-guarded and parameterised (`DB::select('... WHERE TABLE_NAME = ?', [...])`).

### XSS — COMPLETE
Blade `{{ }}` escaping throughout; `SecurityHeaders` middleware ships a CSP. No `{!! !!}` unescaped output found in views.

### CSRF — COMPLETE
State-changing routes sit behind Laravel's CSRF verification; documented exemptions are webhook/API endpoints that authenticate with bearer tokens instead.

### IDOR / tenant isolation — COMPLETE
Tenant-scoped Eloquent queries plus `EnsureTenantStaff`/`EnsureSuperAdmin`/`RequirePortalPermission` middleware. Cross-tenant access is covered by dedicated feature tests, and the browser suite confirms it end-to-end (customer → `/dashboard`, `/admin`, `/staff/payroll`, `/vendor/finance` all denied).

### Broken access control (verified in a real browser) — COMPLETE
Playwright `tests/Browser/website.spec.ts` (2026-12-17, 8/8 passed):

- 31 protected routes: guest must be redirected to login or receive 401/403 — **no leaks**
- Super Admin, Tenant Owner and Customer each log in and open their own dashboards
- Customer is refused tenant administration routes

### Rate limiting — COMPLETE
Registered limiters (`public-pages`, `public-availability`, `reload-protection`, Livewire upload `throttle:10,1`) are asserted by `PlatformHardeningTest`.

### Session security — COMPLETE
Encrypted, Secure, SameSite=lax cookies with database-backed sessions in production configuration.

### Payment gateways and charging surfaces — COMPLETE
- `composer.json` contains **no** Stripe/PayPal/JazzCash/EasyPaisa/razorpay package
- `routes/` contains **no** gateway initiation or webhook route (the only webhook is Meta WhatsApp Cloud API)
- `app/` contains no gateway client classes; `ServicePayment::LEGACY_METHODS` and `CashOnlyPayments` docblocks only reference legacy *labels* on historical rows
- `CashOnlyPayments::assert()` rejects any non-`CASH` method for **new** payment records at every validation and service boundary
- Scheduled commands contain **no** financial job (only subscription-expiry audit, hold expiry, encrypted backup)
- No `app/Jobs` directory exists

### Free-launch financial gates — COMPLETE
`config/platform.billing_enabled`, `platform.commission.withholding_enabled`, `referral.rewards_enabled` and `subscription.proration.enabled` all default to `false`, with explicit `=false` entries in `.env.example` and `.env.production.example`.

This cycle found and fixed a real gap: commission was still *computed* (default 5%) while billing was off. `CommissionRateService::forTenant()` and `ServiceBookingService::calculateFinancials()` now resolve **0.0** while billing is disabled, and `tests/Feature/FreeLaunchNoCommissionPolicyTest.php` (6 tests) pins that behaviour against deliberately aggressive stored rates.

### Secret leakage — COMPLETE
- `.env`, `.env.production` are gitignored (`.gitignore:6`, `:8`); `git ls-files` shows no tracked `.env`, key or credential file
- `.env.example` / `.env.production.example` contain placeholders only, with all paid-feature flags explicitly `false`
- `.env.production` intentionally has **no** `APP_KEY` — the owner generates it on the server (owner checklist item, not a leak)
- Backups are stored under `storage/app/backups` with `.htaccess` deny + `index.html` guard

### Backup tamper detection — COMPLETE
Payload format `ENC:v2:` + IV + HMAC-SHA256 + ciphertext, key-derived via HKDF (`riwaj_backup_cipher`, `riwaj_backup_mac`); a SHA-256 sidecar file is written per backup. The DR drill rejects a wrong key with "MAC mismatch" — verified live during this cycle.

---

## 4. Defects found and fixed in the security/reliability controls

| # | Defect | Impact | Fix |
|---|--------|--------|-----|
| 1 | `backup:restore-test` reported `DR DRILL READY` / "Completed Successfully" **without ever creating the target database or importing one statement** (row-count table hard-coded to zeros) | Disaster-recovery control gave false assurance | Real restore: creates isolated DB, imports payload, compares row counts per table, returns FAILURE on any mismatch; `--force-dr-test-db` is now enforced; non-MySQL drivers fail loudly instead of pretending |
| 2 | `BackupDatabaseCommand::generateSqlFallback()` wrote a 3-line header comment and reported success | Hosts without `mysqldump` produced "backups" containing no schema and no data | Built-in PDO exporter dumps schema + rows for MySQL and SQLite (binary-safe hex literals), throws on failure so the command reports FAILURE |
| 3 | SQLite branch of `backup:database` wrote a header-only placeholder for `:memory:`/missing file DBs and reported success | Same silent-empty-backup risk on SQLite | Uses the real SQL exporter; file-backed SQLite still copied byte-for-byte |

Regression coverage added in `tests/Feature/BackupAndDisasterRecoveryTest.php` (5 tests, 21 assertions, passing): schema+rows present in export, probe row present, raw dump round-trip, DR drill refuses to claim success without MySQL.

---

## 5. Not verifiable here

| Item | Status | Why |
|------|--------|-----|
| Real ClamAV daemon scan (EICAR through the daemon) | BLOCKED | No `clamd` on this workstation; rule/quarantine logic verified by tests |
| SMTP delivery / credential handling with a real server | BLOCKED | No SMTP credentials (never requested in chat) |
| External penetration test / WAF / DDoS perimeter | NOT STARTED | Requires owner infrastructure |
| Production secret rotation | OUT OF SCOPE | No production access; no deployment performed |

---

## Verdict

**SECURITY AUDIT: COMPLETE (code and dependency level), with PARTIAL coverage of daemon-dependent controls.**

All dependency advisories known to Composer were remediated and re-audited to zero; application-level controls (auth, tenant isolation, CSRF, rate limiting, session, cash-only payments, free-launch financial gates, backup integrity) are verified by automated tests and by a real-browser RBAC suite. ClamAV daemon scanning and SMTP remain BLOCKED on external credentials/services; no external penetration test was performed.
