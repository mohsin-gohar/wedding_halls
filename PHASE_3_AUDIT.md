# PHASE 3 — Database & Data Integrity

**Phase:** 3 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

---

## 1. Scope covered

76 migrations, 6 seeders, model relationships, FK/index/constraint integrity,
nullability/defaults, reference-collision handling, rollback safety, seed idempotency,
production-safety of demo/analytics seeders, transaction boundaries.

---

## 2. Files reviewed

| File | Status |
|---|---|
| `database/migrations/2026_12_22_000003_backfill_utility_expense_links.php` | REVIEWED (full) — F1 |
| `database/migrations/2026_12_23_000001_harden_financial_foreign_keys_and_unique_indexes.php` | REVIEWED (full) — F20 |
| `database/migrations/2026_12_20_000002_add_unique_kot_booking_index_if_clean.php` | REVIEWED (full) — F19 |
| `database/migrations/2026_12_10_000001_cash_only_financial_integrity.php` | REVIEWED (down/up) — F18 |
| `database/migrations/2026_12_08_000001_add_hierarchy_and_seo_to_vendor_categories.php` | REVIEWED (Phase 0) |
| `database/seeders/DatabaseSeeder.php` | REVIEWED (run + guards) — F21 |
| `database/seeders/AnalyticsDataSeeder.php` | REVIEWED — F22 |
| `database/seeders/VendorCategorySeeder.php` | REVIEWED (Phase 0) |
| `app/Models/Booking.php` | REVIEWED — F7 |
| `app/Models/ServiceBooking.php` | REVIEWED (reference generator) |
| `app/Models/*` relationships | REVIEWED (63 models, key relations) |
| `tests/Feature/BookingConcurrencyTest.php` | REVIEWED + run |
| `tests/Feature/ErpIntegrityHardeningRegressionTest.php` | REVIEWED + run |

---

## 3. Findings

### F1 — Historical utility backfill date handling — **CONFIRMED, FIXED**
- **Location:** `2026_12_22_000003_backfill_utility_expense_links.php:40`
- **Evidence:** `optional($log->created_at)->format('Y-m-d') ?? now()->toDateString()`.
  Raw `DB::table()` rows return `created_at` as a **string**; `Optional::__call` forwards
  `format()` to the string → `Error: Call to undefined method format() on string`.
  The `?? now()` fallback never runs because the error is thrown first.
- **Impact:** the migration aborts on any database that actually has utility logs
  (empty test DBs never hit the loop, which is why CI stayed green).
- **Fix:** new `resolveExpenseDate()` helper parses defensively
  (`Carbon::parse(...)->toDateString()`) and falls back to today on null/empty/garbage.

### F7 — Booking reference collision safety — **CONFIRMED, FIXED**
- **Location:** `app/Models/Booking.php::generateReference()`
- **Evidence:** `'BK-'.now()->format('Ym').'-'.strtoupper(substr(uniqid(), -5))` —
  `uniqid()` is time-derived and can repeat inside the same second; no existence re-check.
  `ServiceBooking` already used `random_bytes()` + `exists()` loop.
- **Impact:** two bookings created in the same second could produce the same reference;
  the new unique index would then abort the insert.
- **Fix:** `random_bytes(4)` + `exists()` re-check loop, matching `ServiceBooking`.

### F20 — FK hardening silently skipped restrictions — **CONFIRMED, FIXED**
- **Location:** `2026_12_23_000001_...:restrictForeignKey()` / `foreignKeyExists()`
- **Evidence:** when the constraint was absent (or the `information_schema` lookup threw),
  the method returned early — the column stayed unprotected with no warning.
- **Impact:** financial tables could keep `cascadeOnDelete` (or no FK at all) after the
  "hardening" migration reported success.
- **Fix:** absent constraint → the FK is **created** with `restrictOnDelete()`; lookup
  failures are logged via `Log::warning` and still attempt creation. Orphan rows now fail
  loudly instead of being skipped.

### F22 — Analytics seeder production safety — **CONFIRMED, FIXED**
- **Location:** `database/seeders/AnalyticsDataSeeder.php`
- **Evidence:** no environment guard; it fabricates bookings, payments and utility rows for
  dashboards.
- **Impact:** `db:seed --class=AnalyticsDataSeeder` on production would inject fake
  financial history.
- **Fix:** throws `RuntimeException` when `app()->environment('production')`.

### F18 — Financial migration rollback dependency order — **VERIFIED (already safe)**
- `2026_12_10_000001_cash_only_financial_integrity::down()` is an intentional no-op
  (irreversible) to protect financial history; no dependency-order hazard exists.
- Same pattern in `2026_12_23_000001` and the utility backfill.

### F19 — Booking/KOT index migration broad exception suppression — **VERIFIED (already safe)**
- `2026_12_20_000002` does **not** use try/catch: it queries for duplicates first and
  skips the unique index with a `Log::warning` when legacy duplicates exist. No broad
  suppression.

### F21 — Core demo seeder partial-execution recovery — **VERIFIED (already safe)**
- `DatabaseSeeder::run()` throws in production and has an idempotency guard
  (`$alreadySeeded` → only re-runs VendorCategory/PermissionMatrix/VendorEcosystem).

---

## 4. Verified correct

| Control | Evidence |
|---|---|
| Fresh migration | `migrate:fresh` clean on disposable DB (76 migrations) |
| No pending migrations | `migrate:status` shows none pending (tested) |
| Financial FKs RESTRICT | information_schema check in tests |
| Unique references | `(tenant_id, booking_reference)`, `(tenant_id, po_number)` |
| Payment idempotency index | `(tenant_id, payment_method, transaction_reference)` |
| Decimal money columns | `decimal:2` casts |
| Seeder idempotency | DatabaseSeeder + VendorCategorySeeder `firstOrCreate` |
| Irreversible financial migrations | documented no-op `down()` |

---

## 5. Phase 3 completion

| Criterion | Status |
|---|---|
| All migrations audited | DONE (76) |
| Fresh migrate + status | DONE |
| Missing columns / mismatches | none found |
| FK / index verification | DONE (tested) |
| Reference collision (F7) | FIXED |
| Rollback dependency order (F18) | VERIFIED safe |
| Index suppression (F19) | VERIFIED safe |
| FK silent skip (F20) | FIXED |
| Seeder recovery (F21) | VERIFIED safe |
| Analytics seeder safety (F22) | FIXED |
| Utility backfill date (F1) | FIXED |
| Regression tests | DONE (7 tests) |

**Phase 3 status: COMPLETE** — 4 fixed (F1, F7, F20, F22), 3 verified safe (F18, F19, F21).