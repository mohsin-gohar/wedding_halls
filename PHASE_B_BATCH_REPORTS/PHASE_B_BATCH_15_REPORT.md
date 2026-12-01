# PHASE B — BATCH 15 REPORT

- **Batch number:** 15
- **Category:** 8 (`database/migrations`) — INVENTORY ONLY (part 3 of ~4)
- **Date:** 2026-12-01
- **Baseline HEAD:** `80a0f6b` (clean tree)
- **Files in batch:** 22

## Files reviewed (exact paths, actual line counts read in full)

| # | Path | Lines read | Status |
|---|------|-----------|--------|
| 1 | database/migrations/2026_11_16_000002_create_payroll_policies_table.php | 1–30 | FULLY READ |
| 2 | database/migrations/2026_11_16_000003_add_payroll_breakdown_to_staff_payrolls_table.php | 1–41 | FULLY READ |
| 3 | database/migrations/2026_11_17_000001_attendance_corrections_and_shift_flags.php | 1–58 | FULLY READ |
| 4 | database/migrations/2026_11_17_000002_agency_property_listings.php | 1–35 | FULLY READ |
| 5 | database/migrations/2026_11_17_120000_salary_source_shift_windows_and_hold_expiry.php | 1–60 | FULLY READ |
| 6 | database/migrations/2026_11_17_130000_link_wage_expenses_to_payroll.php | 1–26 | FULLY READ |
| 7 | database/migrations/2026_11_17_160000_add_listing_columns_to_halls_table.php | 1–55 | FULLY READ |
| 8 | database/migrations/2026_11_20_000001_create_subscription_plans.php | 1–39 | FULLY READ |
| 9 | database/migrations/2026_11_20_000002_create_tenant_enhancements.php | 1–66 | FULLY READ |
| 10 | database/migrations/2026_11_20_000004_create_vendor_wallets.php | 1–32 | FULLY READ |
| 11 | database/migrations/2026_11_20_000005_create_shift_scheduling.php | 1–50 | FULLY READ |
| 12 | database/migrations/2026_11_20_000006_create_unified_cart.php | 1–44 | FULLY READ |
| 13 | database/migrations/2026_11_20_000007_create_catering_menu.php | 1–47 | FULLY READ |
| 14 | database/migrations/2026_11_20_000008_create_photography_car_fleets.php | 1–49 | FULLY READ |
| 15 | database/migrations/2026_11_20_000009_create_rfq_contract_dispatch.php | 1–109 | FULLY READ |
| 16 | database/migrations/2026_11_20_000010_enhanced_tenants.php | 1–17 | FULLY READ |
| 17 | database/migrations/2026_11_20_mixed_shift_definitions.php | 1–48 | FULLY READ |
| 18 | database/migrations/2026_11_26_000001_add_expense_void_metadata.php | 1–39 | FULLY READ |
| 19 | database/migrations/2026_11_26_000002_link_utility_logs_to_expenses.php | 1–30 | FULLY READ |
| 20 | database/migrations/2026_12_01_000001_create_vendor_ecosystem_tables.php | 1–232 | FULLY READ |
| 21 | database/migrations/2026_12_01_000002_create_service_booking_and_finance_tables.php | 1–175 | FULLY READ |
| 22 | database/migrations/2026_12_01_000003_create_workspace_support_review_tables.php | 1–188 | FULLY READ |

- **Files fully reviewed:** 22
- **Files partially reviewed:** 0
- **Access-blocked files:** 0

## New findings and severity

### PB-B15-001 — P3 (Confirmed) — photographer_packages has no tenant_id (confirms PB-B01-001)
- **File/line:** `database/migrations/2026_11_20_000008_create_photography_car_fleets.php:12-25`
- **Behavior:** `photographer_packages` is created with `id`, `name`, `slug`, rates, flags, `addons`, `is_active`, timestamps — **no `tenant_id`**. The `PhotographerPackage` model declares a `tenant()` BelongsTo relation that can never resolve.
- **Impact:** Photographer packages are a global catalog; the model's `tenant()` relation is dead code. If per-vendor photographer packages are expected, this is a missing-feature gap.
- **Required remediation:** Either remove the dead `tenant()` relation from the model, or add `tenant_id` + scoping in a new migration.
- **Suggested regression test:** Assert `PhotographerPackage` has no `tenant_id` attribute (documents current global behavior).

### PB-B15-002 — P3 (Confirmed, cosmetic) — Old "Jashn Planner" branding in migration comment
- **File/line:** `database/migrations/2026_11_20_000001_create_subscription_plans.php:11`
- **Behavior:** Comment reads "Enhanced subscription plans table for Jashn Planner enterprise tiers".
- **Impact:** Comment-only; no runtime effect. Brand inconsistency.
- **Required remediation:** Update comment to "Riwaj Grand".

### PB-B15-003 — P3 (Observation) — Empty no-op migration
- **File/line:** `database/migrations/2026_11_20_000010_enhanced_tenants.php:7-16`
- **Behavior:** `up()`/`down()` are empty; migration does nothing.
- **Impact:** Dead migration; harmless.
- **Required remediation:** None required; documented.

## Confirmed defects
- **PB-B15-001 (P3):** photographer_packages missing tenant_id (confirms PB-B01-001).
- **PB-B15-002 (P3):** Old Jashn Planner branding in migration comment.

## Dependencies requiring follow-up
- `app/Models/PhotographerPackage.php` — resolve dead `tenant()` relation (PB-B15-001 / PB-B01-001).

## Updated review coverage
- **Batch 15:** 22 files newly FULLY READ.
- **Cumulative FULLY READ:** 247 + 22 = **269**.
- **Remaining INVENTORY ONLY:** 334 − 22 = **312**.
- **Remaining PARTIAL:** 14.
- **Eligible-file full-read coverage:** 269 / 595 ≈ **45.2%**.

## Next unread path (checkpoint)
- **Next batch (16):** `database/migrations` part 4 (remaining ~13 files: `2026_12_05` through `2026_12_24`) + `database/seeders` INVENTORY ONLY.