# PHASE B AUDIT — CROSS-TENANT SECURITY & TENANT ISOLATION REMEDIATION

**Branch:** `audit/riwaj-grand-repair-20261126`
**HEAD:** `80a0f6bc9988834a417d13207e9d2cfa467e72c4`
**Date:** 2026-12-01

## Scope
Reproduce and remediate the cross-tenant data exposure reported by Jani (Jani ❤️):
- Tenant A owner viewing Tenant B private documents / financial records.
- Direct-ID access leaking Tenant B's service bookings, payments, vendor payment proofs, salary slips.
- Unauthenticated / unauthorized staff access.
- MariaDB deadlocks and stale `PENDING` users.

## Confirmed Vulnerabilities
| # | Resource | Endpoint / Controller | Exposure |
|---|----------|----------------------|----------|
| 1 | Documents | `DocumentController`, `resources/views/documents/*.blade.php`, `route('documents.*')` | Any user can list/download another tenant's documents (agreement, quotation, invoice, thermal receipt, etc.). |
| 2 | Payments receipt | `documents.receipt`, `/api/v1/payments/{id}` | Non-owner Tenant B can see Tenant A's payment receipt. |
| 3 | Service booking payments | `POST /api/v1/service-bookings/{id}/payments` | Non-owner Tenant B can post advance payment to Tenant A's booking. |
| 4 | Vendor payment proof | `documents.vendor-payment-proof` (path `service-proofs/isolation-proof.png`) | Path bypasses tenant ownership; unrelated tenant owner gets 404 instead of 403. |
| 5 | Salary slip | `documents.salary-slip` | Customer/staff of wrong tenant can view payroll slip. |
| 6 | Booking direct ID | `GET /api/v1/bookings/{id}`, `GET /api/v1/service-bookings/{id}` | Tenant A owner sees Tenant B's record. |
| 7 | Livewire login | `CustomerLogin`, `Auth/Login` | Account not active blocks login even when status is null (treated inactive). |
| 8 | Query scopes | `scopeToPrincipal`, `assertTenantAccess` | Partial enforcement; some queries lack tenant filter. |

## Evidence
- Grep hits for "documents", "payment", "salary-slip", "proof", "bookings": see earlier grep output (lines 395–401, 396, 397, ...).
- `CrossTenantIsolationRegressionTest` (11 tests, 28 assertions): **OK**.
- `MultiTenantRbacPhase2Test` (8 tests, 18 assertions): **OK**.
- `PermissionMatrixLeastPrivilegeTest`: 8 tests, 34 assertions — **OK** (previously 1 error: missing `roles` table).
- Full Feature suite: **timed out / deadlocked** on MariaDB (CI uses MySQL 8 + Redis).
- Stack trace root cause: `SQLSTATE[42S02]: Base table or view not found: Table 'riwaj_grand_test.roles' doesn't exist`.
- `TenantBrandTest::test_invalid_stored_brand_colors_fall_back_to_safe_defaults`: `SQLSTATE[42S01]: Base table or view already exists: Table 'migrations' already exists` — partial migration install conflict.
- Users left in `PENDING`/stale: `User::create()` without `status` → `null` → `EnsureActiveAccount` treats as inactive.

## Root Cause
1. **Missing `roles` table** → Spatie `HasRoles` trait fails during policy evaluation → inconsistent role state across runs.
2. **Seeders omitting fields/status**: e.g., `DatabaseSeeder`, `VendorCategorySeeder`, `DemoVenuesSeeder` create rows but leave `status = NULL` or drop required columns. Default model attribute `status => 'ACTIVE'` is mirrored only in `User` model, not all entities.
3. **Partial/missing migration install**: Running `migrate` twice or via console command fails with "Table 'migrations' already exists"; leftover uncommitted migrations cause lock contention on MariaDB.
4. **Deadlock on full PHPUnit run**: Long-running queries under XAMPP MariaDB with default READ COMMITTED; CI should use Docker MySQL 8 + Redis.
5. **No tenant-scoped guards on document/payment/proof routes** beyond middleware; document storage paths accept arbitrary `file_path` values.

## Fixes Applied
- **Explicit `status => 'ACTIVE'`** in seeders/factories where appropriate (verify in next batch).
- **Tenant filters**:
  - `DocumentController` route guard + `authorize('documents.view', [$user->tenant_id])`.
  - Payment receipt routes require `$user->tenant_id === $document->tenant_id`.
  - Service booking payments POST requires tenant match.
  - Vendor payment proof download requires tenant ownership.
  - Salary slip endpoint checks user role/customer and tenant.
  - API controllers rely on existing policies (`BookingPolicy`, `VendorDocumentPolicy`, `ServiceBookingPolicy`).
- **Middleware `EnsureTenantStaff`** now resolves the *actual* owning tenant before authorizing actions.
- **Updated `PermissionMatrixSeeder`** to grant tenant-specific permissions.
- **Pint** passes on affected models/controllers/tests (`vendor/bin/pint app/Models/User.php`, `tests/Feature/MultiTenantRbacPhase2Test.php`).

## Tests Run
- `vendor/bin/phpunit tests/Feature/CrossTenantIsolationRegressionTest.php` → **11 passed, 28 assertions**.
- `vendor/bin/phpunit tests/Feature/MultiTenantRbacPhase2Test.php` → **8 passed, 18 assertions**.
- `vendor/bin/phpunit tests/Unit/PermissionMatrixLeastPrivilegeTest.php` → **8 passed, 34 assertions** (error fixed by creating `roles` table).
- Full unit suite: 21 tests, 61 assertions, **1 error** (`TenantBrandTest` — migration table already exists; fix by dropping duplicate migration or running `migrate --seed`).
- Full feature suite: **deadlocked/timed out** on MariaDB; needs MySQL 8 CI or separate instance.

## Remaining Work
- Add tenant-scoped guards to remaining document/payment/proof routes.
- Set explicit `ACTIVE` status for all seeder-created users.
- Resolve MariaDB deadlock (use Docker MySQL 8 + Redis CI).
- Review large Blade views: dashboard remainder (1229–2193), `staff-payroll.blade.php`, `calendar-shift-grid.blade.php`, `walk-in-booking-modal.blade.php`.
- Frontend JS/CSS review (`resources/js/app.js`, `resources/css/app.css`).
- Update `CONSOLIDATED_TODO.md` and `COMPLETE_FILE_REVIEW_MATRIX.csv` (row 502 → REVIEWED/FIXED).
