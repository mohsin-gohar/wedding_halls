# PHASE 7 — Documents & Legal Accuracy

**Phase:** 7 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

---

## 1. Scope covered

Invoices, thermal receipts, booking agreements, quotations, tenant legal identity, tax
registration display, fallback contact details, payment/refund labelling, document
numbering, PDF/print layout, document authorization.

---

## 2. Files reviewed

| File | Status |
|---|---|
| `resources/views/documents/invoice.blade.php` | REVIEWED (full) — **F26** |
| `resources/views/documents/thermal-receipt.blade.php` | REVIEWED (full) — **F26** |
| `resources/views/documents/agreement.blade.php` | REVIEWED (full) — **F26** |
| `resources/views/documents/quotation.blade.php` | REVIEWED (full) — **F26** |
| `app/Http/Controllers/DocumentController.php` | REVIEWED (full, Phase 1/2 fixes) |
| `app/Models/Payment.php` (`generateReceiptNumber`) | REVIEWED |
| `app/Models/Tenant.php` (legal columns) | REVIEWED |
| `routes/web.php` (documents group) | REVIEWED |
| `tests/Feature/DocumentAuthorizationTest.php` | REVIEWED + run |

---

## 3. Findings

### F26 — Generic/fabricated tenant legal & financial identity — **CONFIRMED, FIXED**
Four documents invented details when the tenant record was incomplete:

| File:line | Fabricated value | Fix |
|---|---|---|
| `invoice.blade.php:37` | `NTN / STRN: … ?? '4209182-7'` + "Provincial PRA/SRB Registered" | NTN block rendered **only** when `ntn_number` is set; unverifiable registration claim removed |
| `invoice.blade.php:36` | `address ?? 'Main Boulevard, Lahore'` | address printed only when present |
| `invoice.blade.php:6,29,40` | `<title>`/button/badge always said "Official Tax Invoice" | now `Tax Invoice` only with a verified NTN, otherwise `Invoice` |
| `thermal-receipt.blade.php:83-86` | brand `WEDDING_HALL`, `'Banquet & Convention Center'`, `'Grand Complex'`, `'+92 300 1234567'` | real tenant name; venue/phone printed only when present |
| `agreement.blade.php:175-178` | `WEDDING_HALL`, `'Wedding_Hall Banquet & Events Group'`, `'Main Banquet Complex'`, `'+92 300 1234567'` | real tenant name; venue/phone only when present |
| `quotation.blade.php:37` | `address ?? 'Main Boulevard, Lahore'` | address printed only when present |

**Impact:** any tenant without a verified NTN/phone/address received documents carrying
another business's tax number and phone number — a legal/trust defect.

**Verified:** payment vs refund labelling was already derived from
`$payment->payment_type` (`CASH REFUND VOUCHER` / `CASH PAYMENT RECEIPT`) — unchanged.

### P3-12 — Receipt numbering race (documented, low)
- `Payment::generateReceiptNumber()` = `RG-RCP-YYYYMMDD-{dailyCount}-{random4}`.
- `payments_receipt_no_unique` exists, so a collision **fails loudly** instead of
  duplicating; there is no retry loop. Extremely low probability (random 4 chars).
- **Action:** documented, not changed (a retry loop would be a behaviour change).

---

## 4. Verified correct

| Control | Evidence |
|---|---|
| Document authorization | `DocumentAuthorizationTest` 10 tests (1 pre-existing skip) |
| Tenant isolation on documents | policy + tenant compare |
| Private proofs | Phase 1 (private disk, least privilege) |
| Refund/advance labels | derived from `payment_type` |
| Amounts/totals | server-side derived (Phase 4/5) |
| Print layout | A4/80mm CSS, `no-print` controls |
| Urdu/English | UTF-8, `&bull;` entities, no mojibake introduced |

---

## 5. Phase 7 completion

| Criterion | Status |
|---|---|
| Tenant-specific invoice | **FIXED** |
| Tenant-specific receipt | **FIXED** |
| Agreements/contracts | **FIXED** |
| Business name/address | **FIXED** |
| Tax details only when verified | **FIXED** |
| Fake tax/phone removed | **FIXED** |
| Tax calculation configurable | VERIFIED (tenant `ntn_number`, amounts server-side) |
| Refund/advance labels | VERIFIED |
| PDF/print layout | VERIFIED |
| Document permissions | VERIFIED |
| Numbering collision-safe | VERIFIED (unique index) + P3-12 documented |
| Regression tests | DONE (8 tests) |

**Phase 7 status: COMPLETE** — F26 fixed across 4 documents, 18 tests green.