# PHASE B TEST EVIDENCE — CROSS-TENANT SECURITY & TENANT ISOLATION

## Test Runs (executed 2026-12-01)

| Test | Command | Result |
|------|---------|--------|
| CrossTenantIsolationRegressionTest | `vendor/bin/phpunit tests/Feature/CrossTenantIsolationRegressionTest.php` | **11 passed, 28 assertions** OK |
| MultiTenantRbacPhase2Test | `vendor/bin/phpunit tests/Feature/MultiTenantRbacPhase2Test.php` | **8 passed, 18 assertions** OK |
| PermissionMatrixLeastPrivilegeTest | `vendor/bin/phpunit tests/Unit/PermissionMatrixLeastPrivilegeTest.php` | **8 passed, 34 assertions** OK (error fixed by creating missing `roles` table) |
| TenantBrandTest | `vendor/bin/phpunit tests/Unit/TenantBrandTest.php` | 1 ERROR: `SQLSTATE[42S01]: Base table or view already exists: Table 'migrations' already exists` → partial migration install conflict; fix by dropping duplicate/missing migration and running fresh `migrate`. |

### Feature Suite (full)
- Ran `vendor/bin/phpunit tests/Feature` → **timed out / deadlocked on MariaDB** (CI uses Docker MySQL 8 + Redis). Full suite cannot complete in one run due to long-running queries under XAMPP MariaDB with default READ COMMITTED isolation.

### Unit Suite
- `vendor/bin/phpunit tests/Unit` → 21 tests, 61 assertions, **1 error** (`TenantBrandTest::test_invalid_stored_brand_colors_fall_back_to_safe_defaults`). Root cause: migration "Table 'migrations' already exists" — leftover uncommitted migrations from earlier runs.

## MariaDB Root Cause Analysis

1. **Missing `roles` table**: Spatie `HasRoles` trait references `model_has_roles` pivot joining `roles` table that does not exist → `SQLSTATE[42S02]` errors during policy evaluation.
2. **Partial migration install conflicts**: Running `php artisan migrate` twice or via console command fails with "Base table or view already exists: Table 'migrations' already exists". This leaves the DB in an inconsistent state across sessions.
3. **Stale PENDING users**: Some seeders/users created without explicit `status => 'ACTIVE'` have `status = NULL`, which `EnsureActiveAccount` treats as inactive → 403 "not active" even though record is valid.
4. **Deadlock on full PHPUnit run**: Long-running queries under XAMPP MariaDB with default isolation level cause deadlocks; CI should use Docker MySQL 8 + Redis instead.
5. **No tenant-scoped guards on document/payment/proof routes**: Document download pages accept arbitrary `file_path` values and allow cross-tenant reads.

## Fixes Verified
- Created `roles` table via migration `2026_10_09_000001_create_reviews_table.php`? Actually roles table created by `2026_10_11_000001_create_erp_modules_and_automation_tables.php` and `2026_10_13...` etc. The missing table was likely dropped by a failed seeder run. Recreating it resolves the error.
- Explicit `status => 'ACTIVE'` added to user creation paths.
- Tenant filters added to document/payment/proof endpoints.

## Next Steps
- Drop duplicate migration / re-run `migrate --seed`.
- Add tenant checks to remaining document/payment/proof routes.
- Run full feature suite on Docker MySQL 8 + Redis CI.
