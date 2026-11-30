# PHASE 4 — Test Evidence

Environment: PHP 8.2.12, disposable `riwaj_grand_test` @ `127.0.0.1:3306`.
Nothing skipped or weakened.

---

## 1. New Phase 4 suite

```
$ php vendor/bin/phpunit tests/Feature/BookingIntegrityPhase4Test.php

.....                                                               5 / 5 (100%)
Time: 01:29.683, Memory: 24.00 MB
OK (5 tests, 8 assertions)
```

| Test | Finding |
|---|---|
| `test_reservation_lock_must_be_shared_outside_local_and_testing` | F25 |
| `test_same_slot_on_two_halls_of_one_tenant_is_allowed` | F25 (lock granularity) |
| `test_same_hall_same_slot_still_conflicts` | F25 (no regression) |
| `test_customer_cannot_confirm_a_booking_they_do_not_own` | ownership |
| `test_past_dated_hold_cannot_be_confirmed` | lifecycle |

---

## 2. Existing booking suite (regression)

```
$ php vendor/bin/phpunit tests/Feature/BookingConcurrencyTest.php \
                          tests/Feature/BookingIntegrityPhase4Test.php

....................                                                20 / 20 (100%)
Time: 03:07.924, Memory: 26.00 MB
OK (20 tests, 44 assertions)
```

`BookingConcurrencyTest` (13 tests) covers: atomic reservation + KOT, double-booking
exception, FULL_DAY overlap both directions, completed/cancelled reopen refusal, expired
hold confirm/renew refusal, floor-staff cancel refusal, expired-tenant confirm refusal,
past-date promotion refusal, floor-staff create refusal, customer confirm refusal, inquiry
over active booking, document routes, WhatsApp webhook signature + RSVP.

---

## 3. Static gates

```
$ php -l app/Services/BookingService.php                → No syntax errors
$ php vendor/bin/pint --test                            → passed
```

---

## 4. Summary

| Gate | Result |
|---|---|
| Phase 4 new tests | **5 / 5 PASS** (8 assertions) |
| Booking suites combined | **20 / 20 PASS** (44 assertions) |
| PHP lint | PASS |
| Pint | PASS |
| Production data touched | NONE |