# PHASE B — BATCH 01 REPORT

- **Batch number:** 01
- **Category:** 1 — `app/Models` (INVENTORY ONLY files)
- **Date:** 2026-12-01
- **Baseline HEAD:** `80a0f6b` (branch `audit/riwaj-grand-repair-20261126`, clean tree)
- **Files in batch:** 40 (all INVENTORY ONLY models)

## Files reviewed (exact paths, actual line counts read in full)

| # | Path | Lines read | Status |
|---|------|-----------|--------|
| 1 | app/Models/ApiToken.php | 1–163 (163) | FULLY READ |
| 2 | app/Models/AttendanceCorrection.php | 1–50 (50) | FULLY READ |
| 3 | app/Models/AttendanceHoliday.php | 1–37 (37) | FULLY READ |
| 4 | app/Models/AuditLog.php | 1–66 (66) | FULLY READ |
| 5 | app/Models/CarFleet.php | 1–54 (54) | FULLY READ |
| 6 | app/Models/ContactInquiry.php | 1–26 (26) | FULLY READ |
| 7 | app/Models/CustomerEvent.php | 1–61 (61) | FULLY READ |
| 8 | app/Models/CustomerEventTask.php | 1–28 (28) | FULLY READ |
| 9 | app/Models/CustomerEventVendor.php | 1–35 (35) | FULLY READ |
| 10 | app/Models/DigitalContract.php | 1–81 (81) | FULLY READ |
| 11 | app/Models/DispatchLog.php | 1–87 (87) | FULLY READ |
| 12 | app/Models/Expense.php | 1–96 (96) | FULLY READ |
| 13 | app/Models/FloorPlan.php | 1–44 (44) | FULLY READ |
| 14 | app/Models/HallChatMessage.php | 1–127 (127) | FULLY READ |
| 15 | app/Models/HallView.php | 1–53 (53) | FULLY READ |
| 16 | app/Models/HallWishlist.php | 1–83 (83) | FULLY READ |
| 17 | app/Models/InventoryItem.php | 1–51 (51) | FULLY READ |
| 18 | app/Models/InventoryLog.php | 1–50 (50) | FULLY READ |
| 19 | app/Models/ListingInquiry.php | 1–44 (44) | FULLY READ |
| 20 | app/Models/MenuItem.php | 1–107 (107) | FULLY READ |
| 21 | app/Models/Notification.php | 1–79 (79) | FULLY READ |
| 22 | app/Models/PayrollPolicy.php | 1–44 (44) | FULLY READ |
| 23 | app/Models/PhotographerPackage.php | 1–74 (74) | FULLY READ |
| 24 | app/Models/PlatformSetting.php | 1–42 (42) | FULLY READ |
| 25 | app/Models/PlatformTask.php | 1–35 (35) | FULLY READ |
| 26 | app/Models/ProcessedWebhookMessage.php | 1–27 (27) | FULLY READ |
| 27 | app/Models/PurchaseOrder.php | 1–37 (37) | FULLY READ |
| 28 | app/Models/Review.php | 1–93 (93) | FULLY READ |
| 29 | app/Models/ShiftDefinition.php | 1–64 (64) | FULLY READ |
| 30 | app/Models/StaffLeave.php | 1–48 (48) | FULLY READ |
| 31 | app/Models/SupportTicket.php | 1–59 (59) | FULLY READ |
| 32 | app/Models/TicketMessage.php | 1–33 (33) | FULLY READ |
| 33 | app/Models/UtilityLog.php | 1–61 (61) | FULLY READ |
| 34 | app/Models/VendorAvailability.php | 1–31 (31) | FULLY READ |
| 35 | app/Models/VendorPackage.php | 1–60 (60) | FULLY READ |
| 36 | app/Models/VendorPayout.php | 1–50 (50) | FULLY READ |
| 37 | app/Models/VendorPortfolioMedia.php | 1–48 (48) | FULLY READ |
| 38 | app/Models/VendorWallet.php | 1–42 (42) | FULLY READ |
| 39 | app/Models/VenueShift.php | 1–49 (49) | FULLY READ |
| 40 | app/Models/WalletTransaction.php | 1–48 (48) | FULLY READ |

- **Files fully reviewed:** 40
- **Files partially reviewed:** 0
- **Access-blocked files:** 0

## New findings and severity

### PB-B01-001 — P3 (Potential risk) — PhotographerPackage tenant scoping incomplete
- **File/line:** `app/Models/PhotographerPackage.php:14-37`
- **Behavior:** The model declares a `tenant()` BelongsTo relation (line 34-37) but `tenant_id` is **not** in `$fillable` (lines 14-23). If the underlying `photographer_packages` table has a `tenant_id` column, mass-assignment of tenant scope is silently blocked; if it has no such column, the relation is dead and the model is effectively global (cross-tenant leakage risk for a vendor-owned catalog).
- **Impact:** Potential cross-tenant data exposure or broken tenant scoping for photographer packages.
- **Required remediation:** Confirm the migration for `photographer_packages` (see `2026_11_20_000008_create_photography_car_fleets.php`) and either add `tenant_id` to fillable + enforce scoping, or remove the dead relation.
- **Suggested regression test:** Assert `PhotographerPackage::create([... 'tenant_id' => ...])` persists tenant_id, and that a query scoped to tenant A never returns tenant B rows.

### PB-B01-002 — P3 (Design decision / observation) — Review dual-hall/polymorphic modeling
- **File/line:** `app/Models/Review.php:21-62`
- **Behavior:** `Review` carries both a `hall_id` FK and a polymorphic `reviewable_type/reviewable_id`. Two sources of truth for the review target.
- **Impact:** Risk of inconsistent `hall_id` vs `reviewable` when reviews are created for marketplace vendors (Tenant) rather than halls.
- **Required remediation:** Document the invariant (hall_id mirrors reviewable when reviewable is a Hall) or enforce it in the creating service.
- **Suggested regression test:** Creating a review with `reviewable` = Tenant leaves `hall_id` null; creating with Hall sets both consistently.

### PB-B01-003 — P3 (Observation) — ShiftDefinition is a global (non-tenant) table
- **File/line:** `app/Models/ShiftDefinition.php:9-38`
- **Behavior:** No `tenant_id`; `tenantVenueShifts()` uses a `hasManyThrough` with `Venue` as intermediate. Global shift catalog shared by all tenants.
- **Impact:** Design decision; acceptable if shift definitions are platform-wide. Confirm no tenant-specific shift customization is expected.
- **Required remediation:** None required; documented as design decision.

### PB-B01-004 — P3 (Observation) — Expense global scope vs. corrections
- **File/line:** `app/Models/Expense.php:43-95`
- **Behavior:** `not_voided` global scope applied; `correctedExpense()` and `scopeWithVoided()` correctly bypass it. `corrections()` HasMany does **not** bypass the scope, so a correction pointing at a voided original would be hidden from `corrections()`.
- **Impact:** Minor: correction chains may appear incomplete in UI if the original was voided.
- **Required remediation:** Confirm intended; optionally add `->withoutGlobalScope('not_voided')` to `corrections()`.
- **Suggested regression test:** Void an expense, add a correction, assert `corrections()` returns it.

## Confirmed defects
- None (no P0/P1/P2 confirmed defects in this batch).

## Dependencies requiring follow-up
- `database/migrations/2026_11_20_000008_create_photography_car_fleets.php` — verify `photographer_packages` schema re: tenant_id (relates to PB-B01-001).
- `app/Services/*` and `app/Livewire/*` that create `Review` rows — verify hall_id/reviewable invariant (PB-B01-002).

## Updated review coverage
- **Batch 01:** 40 files newly FULLY READ.
- **Cumulative FULLY READ (from matrix):** 96 (Phase A) + 40 = **136**.
- **Remaining INVENTORY ONLY:** 475 − 40 = **435**.
- **Remaining PARTIAL:** 24 (none in this batch).
- **Eligible-file full-read coverage:** 136 / 595 ≈ **22.9%**.

## Next unread path (checkpoint)
- **Next batch (02):** `app/Http/Controllers` — starting with `app/Http/Controllers/Api/BookingController.php` (INVENTORY ONLY, 393 lines), then `app/Http/Controllers/WhatsAppWebhookController.php` (287), and remaining INVENTORY ONLY controllers.