# PHASE 4 — Fixes

No booking rule was relaxed. No historical booking was modified.

---

## 1. F25 — Fail-closed reservation lock

`app/Services/BookingService.php`

```php
private function reservationLock(string $lockKey): \Illuminate\Contracts\Cache\Lock
{
    $store = (string) config('booking.lock_store');

    // An `array` store is per-process: two nodes would each hold a different
    // lock and could reserve the same hall/date. Fail closed instead.
    if ($store === 'array' && ! app()->isLocal() && ! app()->runningUnitTests()) {
        throw new \RuntimeException(
            'Reservation locking requires a shared cache store. '
            .'Set BOOKING_LOCK_STORE to database or redis before accepting bookings.'
        );
    }

    return Cache::store($store)->lock($lockKey, 600);
}
```

Both call sites now use it:

```php
$lock = $this->reservationLock($lockKey);   // createReservation()
$lock = $this->reservationLock($lockKey);   // transitionStatus()
```

---

## 2. Files changed

| File | Change |
|---|---|
| `app/Services/BookingService.php` | F25 helper + 2 call sites |
| `tests/Feature/BookingIntegrityPhase4Test.php` | NEW — 5 tests |

---

## 3. Deliberately NOT changed

- No unique index added on `(hall_id, event_date, slot_type)` — it would forbid the
  legitimate multiple INQUIRY/CANCELLED rows the product allows.
- No change to FULL_DAY conflict semantics.
- No change to cancellation/refund rules (Phase 5).
- No change to pricing or customer-supplied financial fields.
- No CI change.