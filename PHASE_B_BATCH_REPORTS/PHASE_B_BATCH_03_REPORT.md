# PHASE B — BATCH 03 REPORT

- **Batch number:** 03
- **Categories:** 5 (`app/Services`), 6 (`app/Support`), `app/Providers`, `app/Console/Commands` (PARTIAL) — INVENTORY ONLY + 1 PARTIAL
- **Date:** 2026-12-01
- **Baseline HEAD:** `80a0f6b` (clean tree)
- **Files in batch:** 10

## Files reviewed (exact paths, actual line counts read in full)

| # | Path | Lines read | Status |
|---|------|-----------|--------|
| 1 | app/Services/DispatchService.php | 1–64 (64) | FULLY READ |
| 2 | app/Services/ExpenseCorrectionService.php | 1–105 (105) | FULLY READ |
| 3 | app/Services/KitchenOrderService.php | 1–145 (145) | FULLY READ |
| 4 | app/Services/PlatformAnalyticsService.php | 1–318 (318) | FULLY READ |
| 5 | app/Services/SubscriptionService.php | 1–268 (268) | FULLY READ |
| 6 | app/Support/CalendarWindow.php | 1–123 (123) | FULLY READ |
| 7 | app/Support/Media.php | 1–114 (114) | FULLY READ |
| 8 | app/Support/ShiftWindows.php | 1–165 (165) | FULLY READ |
| 9 | app/Providers/AppServiceProvider.php | 1–101 (101) | FULLY READ |
| 10 | app/Console/Commands/CheckSubscriptionExpiry.php | 1–54 (54) | FULLY READ (was PARTIAL) |

- **Files fully reviewed:** 10
- **Files partially reviewed:** 0
- **Access-blocked files:** 0

## New findings and severity

### PB-B03-001 — P2 (Confirmed defect) — Old "Jashn Planner" branding in DispatchService
- **File/line:** `app/Services/DispatchService.php:34,40`
- **Behavior:** Outbound WhatsApp/SMS messages contain `"Welcome to Jashn Planner!"` (line 34) and `"Visit jashnplanner.com"` (line 40). The product is Riwaj Grand.
- **Impact:** Customers receive mis-branded confirmations; legal/brand inconsistency; wrong domain in SMS.
- **Reproduction:** Call `DispatchService::sendBookingConfirmation(...)` and inspect `sendWhatsAppBookingConfirmation`/`sendSMSConfirmation` message bodies.
- **Required remediation:** Replace "Jashn Planner" → "Riwaj Grand" and `jashnplanner.com` → configured brand domain (e.g. `config('platform.root_domain')`).
- **Suggested regression test:** Assert message body contains "Riwaj Grand" and does not contain "Jashn".

### PB-B03-002 — P3 (Observation) — DispatchService is a stub (logs only)
- **File/line:** `app/Services/DispatchService.php:50-63`
- **Behavior:** `sendWhatsApp`/`sendSMS`/`logDispatch` only `Log::info`; no real gateway. `GuzzleClient` is constructed but unused.
- **Impact:** Dispatch is non-functional in production (messages never actually sent). May be intentional (WhatsApp handled by WhatsAppWebhookController/NotificationService).
- **Required remediation:** Confirm whether DispatchService is dead code or should delegate to NotificationService; remove unused GuzzleClient if dead.
- **Suggested regression test:** N/A (design decision).

### PB-B03-003 — P3 (Observation) — PlatformAnalyticsService uses spread on arrays
- **File/line:** `app/Services/PlatformAnalyticsService.php:112,196`
- **Behavior:** `max(1, ...$allValues)` / `max(1, ...$inflowVals, ...$subscriptionVals)`.
- **Impact:** Fine for small fixed-size arrays (7/12/4 points). No issue.
- **Required remediation:** None.

## Confirmed defects
- **PB-B03-001 (P2):** Old Jashn Planner branding in DispatchService (confirmed).

## Dependencies requiring follow-up
- `config/platform.php` `root_domain` / brand name config for PB-B03-001 remediation.
- `app/Services/NotificationService.php` (FULLY READ) — confirm whether DispatchService is superseded (PB-B03-002).

## Updated review coverage
- **Batch 03:** 10 files newly FULLY READ (9 INVENTORY ONLY + 1 PARTIAL).
- **Cumulative FULLY READ:** 150 + 10 = **160**.
- **Remaining INVENTORY ONLY:** 421 − 9 = **412**.
- **Remaining PARTIAL:** 24 − 1 = **23**.
- **Eligible-file full-read coverage:** 160 / 595 ≈ **26.9%**.

## Next unread path (checkpoint)
- **Next batch (04):** `app/Livewire` INVENTORY ONLY components (large set) — starting with `AdminDashboard.php` (1299), `CustomerEventWorkspace.php` (592), `DirectBooking.php` (262), `ExpenseTracker.php` (529), `FloorPlanDesigner.php` (377), `HallReviews.php` (203), etc.