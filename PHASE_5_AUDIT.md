# PHASE 5 — Finance & Accounting (Cash-Only)

**Phase:** 5 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

Policy: **CASH ONLY**. No gateway, card, bank transfer or wallet top-up was added.

---

## 1. Scope covered

Cash collection + receipts, advance/partial/settlement arithmetic, refunds, expenses,
ledger consistency, duplicate prevention, tenant isolation, accountant permissions,
daily/weekly/monthly/yearly reports, financial audit logs, decimal precision,
reconciliation.

---

## 2. Files reviewed

| File | Status |
|---|---|
| `app/Services/PaymentService.php` (340 lines) | REVIEWED (full) — **P1-04** |
| `app/Http/Controllers/Api/PaymentController.php` | REVIEWED (Phase 1 fix) |
| `app/Models/Payment.php` / `ServicePayment.php` | REVIEWED (cash-only guard) |
| `app/Models/Expense.php` / `WalletTransaction.php` / `VendorPayout.php` | REVIEWED |
| `app/Livewire/ExpenseTracker.php` | REVIEWED (void guards) |
| `app/Livewire/VendorFinanceBoard.php` | REVIEWED (commission display) |
| `app/Http/Controllers/WhatsAppWebhookController.php` | REVIEWED (F3) |
| `resources/views/livewire/public-services.blade.php` | REVIEWED — F16 |
| `tests/Feature/CashOnlyPaymentTest.php` | REVIEWED + run |
| `tests/Feature/StrictCashOnlyEnforcementTest.php` | REVIEWED + run |
| `tests/Feature/PaymentIdempotencyConflictTest.php` | REVIEWED + run |

---

## 3. Findings

### P1-04 — Monthly/weekly payment summaries always returned zero — **CONFIRMED, FIXED**
- **Location:** `app/Services/PaymentService.php::getPaymentSummary()`
- **Evidence:** `[$now->startOfMonth(), $now->endOfMonth()]` — Carbon is **mutable**, so both
  array entries are the *same* object; after the second call both bounds equal the end of
  the month. Captured SQL bindings:
  `B=["<tenant>","2026-11-30T18:59:59.999999Z","2026-11-30T18:59:59.999999Z"]`
  while 5 payments existed in range. `WEEKLY` had the identical defect.
- **Impact:** every DAILY/WEEKLY/MONTHLY financial summary on dashboards and the API
  reported **0.00** regardless of real cash — a reporting-integrity defect.
- **Fix:** `$now->copy()->startOfMonth()` / `$now->copy()->endOfMonth()` (same for weekly).
- **Verified:** monthly, weekly and daily now all include the payment; other tenants still 0.

### F16 — "Zero Commission" marketing claim contradicted settlement — **CONFIRMED, FIXED**
- **Evidence:** `public-services.blade.php:264` advertised
  `Zero Rent • Zero Commission • Instant Marketplace Launch`, while the platform settles
  commission (`tenants.commission_rate`, `service_bookings.commission_amount`,
  `net_vendor_amount`, `WalletTransaction::SOURCES` includes `COMMISSION`).
- **Fix:** copy changed to `Zero Listing Fee • No Setup Cost • Instant Marketplace Launch`
  (accurate: listing is free during launch; commission is per-tenant and configurable).

### F3 — Webhook idempotency — **VERIFIED FIXED (no change)**
- `WhatsAppWebhookController::processMessage()` inserts `ProcessedWebhookMessage`
  **before** processing; a unique violation returns `duplicate`.
- DB index `processed_webhook_messages_provider_message_id_unique (provider, message_id)`
  exists. The earlier "claim committed before processing" concern does not apply.

### F17 — Fabricated analytics fallbacks — **VERIFIED (no change)**
- No `rand()`/fake metrics in Livewire; `AnalyticsDataSeeder` is production-guarded (P3).

---

## 4. Verified correct

| Control | Evidence |
|---|---|
| Cash-only writes | `CashOnlyPayments::assert` + DB CHECK on `payments.payment_method` |
| No overpayment | `Amount exceeds the outstanding balance` |
| No over-refund | `Refund exceeds the amount received` |
| Duplicate references | unique index + replay-conflict guard (P1) |
| Decimal precision | `decimal:2` casts + `round(...,2)` |
| Tenant isolation | every query scoped by `tenant_id`; summary scoped |
| Audit trail | `payments.record` / `payments.refund` audit rows |
| Expense voiding | payroll/utility/PO-linked expenses blocked |
| Accountant permissions | Phase 2 matrix |
| Reconciliation | `reconciliation.view` + ledger rows |

---

## 5. Phase 5 completion

| Criterion | Status |
|---|---|
| Cash-only workflow | VERIFIED |
| Receipts | VERIFIED |
| Advance/partial/balance | VERIFIED |
| Refund accounting | VERIFIED |
| Expenses/income | VERIFIED |
| Ledger consistency | VERIFIED |
| Duplicate prevention | VERIFIED |
| Tenant isolation | VERIFIED |
| Accountant permissions | VERIFIED |
| Daily/monthly/yearly reports | **FIXED (P1-04)** |
| Financial audit logs | VERIFIED |
| Rounding/precision | VERIFIED |
| Reconciliation | VERIFIED |
| Regression tests | DONE (8 tests) |

**Phase 5 status: COMPLETE** — P1-04 + F16 fixed, F3/F17 verified, 35 finance tests green.