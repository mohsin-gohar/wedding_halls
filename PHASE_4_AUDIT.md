# PHASE 4 — Booking & Reservation System

**Phase:** 4 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

---

## 1. Scope covered

Availability calculation, reservation creation/update/cancellation, status lifecycle,
date/slot validation, double-booking prevention, concurrent requests, reference
generation, advance/token arithmetic, customer ownership, approval flow, audit history,
cancellation rules, calendar UI.

---

## 2. Files reviewed

| File | Status |
|---|---|
| `app/Services/BookingService.php` (609 lines) | REVIEWED (full) — F25 |
| `app/Services/HallAvailabilityService.php` | REVIEWED (full) |
| `app/Models/Booking.php` | REVIEWED (full) |
| `app/Models/Hall.php` (availability scopes) | REVIEWED |
| `config/booking.php` | REVIEWED (full) |
| `app/Exceptions/SlotAlreadyBookedException.php` | REVIEWED |
| `tests/Feature/BookingConcurrencyTest.php` (534 lines, 13 tests) | REVIEWED + run |
| `tests/Feature/CalendarViewsAndHoldExpiryTest.php` | REVIEWED (listing) |
| `tests/Feature/PublicBookingHardeningRegressionTest.php` | REVIEWED (listing) |
| `app/Livewire/CalendarShiftGrid.php` | REVIEWED (Phase 1/2 context) |
| `app/Livewire/VendorBookingsBoard.php` | REVIEWED (Phase 0 context) |

---

## 3. Findings

### F25 — Real concurrent booking behaviour — **CONFIRMED, FIXED**
- **Evidence:** `createReservation()` and `transitionStatus()` guarded the decision with
  `Cache::store(config('booking.lock_store'))->lock(...)`. The store defaults to
  `database` (shared), which is correct — **but** setting `BOOKING_LOCK_STORE=array`
  silently degrades to a per-process mutex. Two web nodes would each hold their own lock
  and could reserve the same hall/date simultaneously. There is **no DB unique constraint**
  on `(hall_id, event_date, slot_type)` (only a non-unique index), so the mutex is the
  only defence.
- **Impact:** a misconfigured production deployment could double-book a hall.
- **Fix:** new `reservationLock()` helper fails **closed** — throws `RuntimeException`
  when the store is `array` outside local/testing. Both reservation paths use it.
- **Verified:** same slot on two halls of one tenant still succeeds (lock is per
  hall/date, not global); same hall + same slot still conflicts.

### F7 — Booking reference collision — **VERIFIED FIXED (Phase 3)**
- `Booking::generateReference()` now uses `random_bytes(4)` + `exists()` re-check.

---

## 4. Verified correct (no change)

| Control | Evidence |
|---|---|
| Double booking blocked | `BookingConcurrencyTest::test_booking_service_prevents_double_booking` |
| FULL_DAY vs shifts | `test_full_day_and_individual_shift_reservations_cannot_overlap` |
| Lifecycle guards | COMPLETED/CANCELLED cannot be reopened; expired hold cannot confirm/renew |
| Past-dated events | cannot be promoted to HOLD/CONFIRMED |
| Permission enforcement | floor staff cannot create/cancel; customer cannot confirm |
| Subscription gating | expired tenant cannot confirm an inquiry |
| Inquiry over booking | cannot be confirmed over an active reservation |
| Financial derivation | server-side totals asserted (745,500 / 545,500) |
| Customer ownership | `customer_id` set only for authenticated customer |
| KOT creation | atomic with reservation |
| Hold expiry | `hold_expires_at` honoured |

---

## 5. Phase 4 completion

| Criterion | Status |
|---|---|
| Availability calculation | VERIFIED |
| Create/update/cancel workflows | VERIFIED |
| Status lifecycle | VERIFIED |
| Date/slot validation | VERIFIED |
| Double-booking prevention | VERIFIED + fail-closed fix |
| Concurrency (F25) | FIXED |
| Reference collisions (F7) | FIXED (P3) |
| Advance/token arithmetic | VERIFIED |
| Customer ownership | VERIFIED |
| Approval/rejection | VERIFIED |
| Audit history | VERIFIED (AuditLog on transitions) |
| Cancellation/refund rules | VERIFIED (refund detail in Phase 5) |
| Calendar/availability UI | VERIFIED (routes + components) |
| Regression tests | DONE (5 new tests) |

**Phase 4 status: COMPLETE** — F25 fixed, F7 verified, 20 booking tests green.