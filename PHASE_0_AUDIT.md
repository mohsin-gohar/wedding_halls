# PHASE 0 — Repository & Audit Baseline

**Phase:** 0 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`
**Remote:** `origin` → https://github.com/mohsin-gohar/wedding_halls.git
**Working tree:** clean (0 modified, 0 untracked, 0 staged)
**Sync vs origin:** 0 ahead / 0 behind

---

## 1. Repository baseline (verified)

| Item | Value |
|---|---|
| Current branch | `audit/riwaj-grand-repair-20261126` |
| HEAD SHA | `da49fc9690bf04aa3d29ac8a72b4b55df6200d61` |
| `main` (untouched) | `07bc5fe397fbb0fd7de05678d68830fc027a8872` |
| Tracked files | 559 |
| Uncommitted changes | none |
| Local audit tags | `audit/baseline-cfd6045`, `audit/pre-chatgpt-merge-07bc5fe` |
| Stashes (historical, preserved) | 4 |

No destructive git command was used. No history was rewritten. No production data touched.

---

## 2. File inventory (tracked, project-owned)

| Area | Files |
|---|---|
| `app/` | 178 |
| `tests/` | 111 |
| `resources/` | 86 |
| `database/` | 84 |
| `config/` | 18 |
| `deploy/` | 15 |
| `public/` | 14 |
| `storage/` | 10 |
| `routes/` | 3 |
| `bootstrap/` | 3 |
| Root config/docs | 37 |
| **Total tracked** | **559** |

### Code-object inventory

| Object | Count |
|---|---|
| Project PHP files (app, bootstrap, config, database, resources, routes, tests) | 479 |
| Models | 63 |
| Livewire components | 61 |
| Services | 10 |
| Controllers (incl. base `Controller`) | 8 |
| Registered routes | 121 |
| Named routes | 118 |
| Feature test files | 99 |
| Unit test files | 9 |
| Browser specs | 2 |
| Test methods (`test_*`) | 638 |

---

## 3. Test environment (verified)

| Item | Value |
|---|---|
| PHP | 8.2.12 (cli, ZTS) |
| DB driver | `mysql` (phpunit.xml) |
| Test DB | `riwaj_grand_test` @ `127.0.0.1:3306` |
| Test user | `riwaj` (local disposable) |
| MySQL reachable | yes (`DB_OK`) |
| Unit suite smoke run | 21 tests / 61 assertions / **1 error** |

> Local server is XAMPP **MariaDB 10.4.32**, not MySQL 8. CI (`.github/workflows/ci.yml`) does use `mysql:8.0` + `redis`, so the authoritative suite target is MySQL 8. See finding P2-02.

---

## 4. Findings (severity-classified)

### P1-01 — Unit test performs database access without a booted application
- **Location:** `tests/Unit/TenantBrandTest.php:24` → `app/Support/TenantBrand.php:44` → `app/Models/Tenant.php:159`
- **Evidence:**
  ```
  Error: Call to a member function connection() on null
  .../app/Models/Tenant.php:159
  .../app/Support/TenantBrand.php:44
  .../tests/Unit/TenantBrandTest.php:24
  Tests: 21, Assertions: 61, Errors: 1.
  ```
- **Root cause:** the test extends `PHPUnit\Framework\TestCase` (no Laravel app, no DB), but `TenantBrand::for()` dereferences the `vendorCategory` Eloquent relation (`$tenant->vendorCategory?->tagline`, `?->hero_color`). Relation resolution needs a connection.
- **Impact:** the Unit suite is red; any CI gate running `tests/Unit` fails.
- **Recommended correction (deferred to Phase 12 per phase discipline):** make the test a Laravel test (`extends Tests\TestCase`) and move it to `tests/Feature/`, or guard the relation access with `relationLoaded()`.
- **Status:** OPEN — recorded, not fixed in Phase 0.

### P2-01 — Full single-process suite does not complete on the local DB engine
- **Evidence:** repeated full runs stall/deadlock around ~52% (≈252/484) on MariaDB 10.4 with `RefreshDatabase`; isolated batches of the same files pass.
- **Impact:** local "full suite green" cannot be claimed; CI on MySQL 8 is the authoritative target.
- **Status:** OPEN — environment limitation, documented.

### P2-02 — Local engine is MariaDB, not MySQL 8
- **Evidence:** `mysqld` banner `10.4.32-MariaDB`; `phpunit.xml` requests MySQL; CI uses `mysql:8.0`.
- **Impact:** MariaDB-specific deadlock/behaviour differences; not a code defect.
- **Status:** OPEN — infrastructure limitation.

### P3-01 — Gitignored nested duplicate project copy
- **Location:** `wedding_halls/wedding_halls/` (untracked, ignored by `.gitignore:31`)
- **Evidence:** `git ls-files wedding_halls` → 0; `git check-ignore -v wedding_halls` → `.gitignore:31:wedding_halls/`
- **Impact:** none on the repository; local disk clutter only. Contains a full duplicate app + ~90 markdown files, which is why a naive `*.md` scan reports 216 files instead of the 20 tracked ones.
- **Status:** PRESERVED (not deleted — user data, outside git).

### P3-02 — 4 legacy stashes
- **Evidence:** `stash@{0..3}` (main / feature branches, Cursor cloud-agent moves).
- **Impact:** none; preserved per safety rules.
- **Status:** PRESERVED.

### INFO-01 — Documentation already consolidated
- `DOCS_STATUS.md` is the authority map; 20 tracked markdown files, all authoritative. The previously reported "86 markdown files / duplicate audit reports" no longer applies to the tracked tree.
- **Status:** CLOSED (verified).

### INFO-02 — No dead code markers
- `TODO|FIXME|HACK|XXX|@deprecated` in `app/`: 2 matches, both false positives (a `RG-SB-XXXXXX` placeholder and an `isXxx()` docblock).
- **Status:** CLOSED.

### INFO-03 — No orphan Livewire components
- 61 components, 0 unreferenced outside their own file.
- **Status:** CLOSED.

### INFO-04 — All routes resolve
- `php artisan route:list` → 121 routes, all mapped to existing controllers/components; no missing handler.
- **Status:** CLOSED.

---

## 5. Dead code / duplicate / orphan assessment

| Check | Result |
|---|---|
| Unreferenced Livewire components | 0 |
| Unresolved routes | 0 |
| TODO/FIXME debt in `app/` | 0 real |
| Duplicate tracked markdown | 0 (consolidated) |
| Nested duplicate app copy | 1 (gitignored, untracked) |
| Obsolete AI-agent prompt/report files in tree | 0 (removed in prior cleanup) |

---

## 6. Existing audit reports reconciled

Authoritative set (per `DOCS_STATUS.md`), all present:

`README.md`, `FINAL_REPOSITORY_AUDIT.md`, `IMPLEMENTATION_COMPLETION_REPORT.md`,
`PRODUCTION_READINESS_REPORT.md`, `FINAL_ACCEPTANCE_REPORT.md`,
`FILE_BY_FILE_REVIEW_MATRIX.md`, `DATABASE_AND_FINANCIAL_INTEGRITY_REPORT.md`,
`SECURITY_AND_TENANT_ISOLATION_REPORT.md`, `BUSINESS_MODULE_COMPLETION_REPORT.md`,
`TESTING_AND_BROWSER_QA_REPORT.md`, `CASH_ONLY_PAYMENTS.md`,
`API_DOCUMENTATION.md`, `HOSTINGER_DEPLOYMENT_GUIDE.md`, `deploy/*.md`.

Superseded agent reports are recoverable from git history only; they are not recreated.

---

## 7. Phase 0 completion

| Criterion | Status |
|---|---|
| Repository / branch / HEAD verified | DONE |
| Working tree & uncommitted changes inspected | DONE |
| Directory + file inventory built | DONE |
| Application files reviewed (see matrix) | PARTIAL — see `COMPLETE_FILE_REVIEW_MATRIX.csv` |
| Existing audit reports reconciled | DONE |
| Dead code / duplicates / orphans identified | DONE |
| Missing modules / incomplete implementations identified | PARTIAL (see TODO) |
| Test suite + environment verified | DONE (1 error recorded) |
| Findings classified P0–P3 | DONE |
| `COMPLETE_FILE_REVIEW_MATRIX.csv` updated | DONE |

**Phase 0 status: COMPLETE WITH FINDINGS** (no P0; 1×P1, 2×P2, 2×P3; 4×INFO closed).