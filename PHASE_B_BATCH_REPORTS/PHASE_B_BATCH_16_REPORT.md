# PHASE B — BATCH 16 REPORT

- **Batch number:** 16
- **Category:** 8 (`database/migrations`) — INVENTORY ONLY (part 4 of 4, final migrations)
- **Date:** 2026-12-01
- **Baseline HEAD:** `80a0f6b` (clean tree)
- **Files in batch:** 14

## Files reviewed (exact paths, actual line counts read in full)

| # | Path | Lines read | Status |
|---|------|-----------|--------|
| 1 | database/migrations/2026_12_05_000001_create_api_tokens_table.php | 1–42 | FULLY READ |
| 2 | database/migrations/2026_12_06_000001_create_vendor_locations_and_harden_references.php | 1–82 | FULLY READ |
| 3 | database/migrations/2026_12_07_000001_add_two_factor_columns_to_users_table.php | 1–47 | FULLY READ |
| 4 | database/migrations/2026_12_07_000002_add_service_bookings_customer_event_foreign_key.php | 1–39 | FULLY READ |
| 5 | database/migrations/2026_12_09_000002_add_processed_at_to_vendor_payouts_table.php | 1–30 | FULLY READ |
| 6 | database/migrations/2026_12_09_000003_harden_payment_webhook_idempotency.php | 1–82 | FULLY READ |
| 7 | database/migrations/2026_12_11_000001_default_new_financial_methods_to_cash.php | 1–44 | FULLY READ |
| 8 | database/migrations/2026_12_11_000002_create_processed_webhook_messages_table.php | 1–31 | FULLY READ |
| 9 | database/migrations/2026_12_11_000003_add_min_guest_count_to_menu_items.php | 1–32 | FULLY READ |
| 10 | database/migrations/2026_12_20_000001_add_trial_ends_at_to_tenants.php | 1–36 | FULLY READ |
| 11 | database/migrations/2026_12_21_000001_add_unique_service_payment_submission_index.php | 1–63 | FULLY READ |
| 12 | database/migrations/2026_12_22_000001_add_service_booking_to_vendor_payouts.php | 1–38 | FULLY READ |
| 13 | database/migrations/2026_12_22_000002_add_expense_corrections.php | 1–48 | FULLY READ |
| 14 | database/migrations/2026_12_22_000003_backfill_utility_expense_links.php | 1–75 | FULLY READ |

- **Files fully reviewed:** 14
- **Files partially reviewed:** 0
- **Access-blocked files:** 0
- **Matrix correction:** Two CSV rows had off-by-one filenames (`2026_12_09_000001_add_processed_at…` and `2026_12_09_000002_harden…`); corrected to the real files `2026_12_09_000002_…` and `2026_12_09_000003_…`.

## New findings and severity

### PB-B16-001 — RESOLVED (was PB-B15-001) — photographer_packages.tenant_id IS added
- **File/line:** `database/migrations/2026_12_06_000001_create_vendor_locations_and_harden_references.php:56-60`
- **Behavior:** This later migration adds `photographer_packages.tenant_id` (nullable FK). The `PhotographerPackage::tenant()` relation is therefore functional after full migration.
- **Impact:** PB-B15-001 is **resolved**; the model relation is NOT dead. Residual note: `tenant_id` is still absent from the model's `$fillable` (PB-B01-001 remains a minor mass-assignment gap).
- **Required remediation:** Add `tenant_id` to `PhotographerPackage::$fillable` (P3).

### PB-B16-002 — P3 (Observation) — Historical migration retains STRIPE/online enum + unique index
- **File/line:** `database/migrations/2026_12_09_000003_harden_payment_webhook_idempotency.php:21-34`
- **Behavior:** Historical migration adds `STRIPE` to `payments.payment_method` enum and a `(payment_method, transaction_reference)` unique index. Comment states online paths were removed and the later cash-only migration supersedes.
- **Impact:** Design decision — historical rows/labels preserved; cash-only enforced by `2026_12_10_000001`. Confirms PB-B13-001 is intentional.
- **Required remediation:** None; documented.

### PB-B16-003 — P3 (Observation) — Irreversible backfill migration
- **File/line:** `database/migrations/2026_12_22_000003_backfill_utility_expense_links.php:53-56`
- **Behavior:** `down()` is intentionally empty (backfilled financial history is not deleted).
- **Impact:** Design decision; safe.
- **Required remediation:** None.

## Confirmed defects
- None (no P0/P1/P2 confirmed defects). All migrations are additive, guarded, and preserve historical financial rows. `2026_12_21_000001` safely skips the unique index when legacy duplicates exist.

## Dependencies requiring follow-up
- `app/Models/PhotographerPackage.php` — add `tenant_id` to fillable (PB-B16-001 / PB-B01-001).

## Updated review coverage
- **Batch 16:** 14 files newly FULLY READ.
- **Cumulative FULLY READ:** 269 + 14 = **283**.
- **Remaining INVENTORY ONLY:** 312 − 14 = **298**.
- **Remaining PARTIAL:** 14.
- **Eligible-file full-read coverage:** 283 / 595 ≈ **47.6%**.
- **All `database/migrations` INVENTORY ONLY files are now FULLY READ.**

## Next unread path (checkpoint)
- **Next batch (17):** `database/seeders` INVENTORY ONLY (8 files) + `database/factories` (2 files) + `routes` (3 files) + `bootstrap` (2 files).