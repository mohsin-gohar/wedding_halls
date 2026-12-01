# PHASE 8 — Test Evidence

Environment: PHP 8.2.12, disposable `riwaj_grand_test` @ `127.0.0.1:3306`.
Nothing skipped or weakened.

---

## 1. New Phase 8 suite

```
$ php vendor/bin/phpunit tests/Feature/NotificationConsentPhase8Test.php

.......                                                             7 / 7 (100%)
Time: 03:01.570, Memory: 26.00 MB
OK (7 tests, 15 assertions)
```

| Test | Finding |
|---|---|
| `test_sms_is_opt_in_by_default` | F23 |
| `test_sms_is_not_sent_without_explicit_consent` | F23 (`Http::assertNothingSent`) |
| `test_sms_is_sent_once_consent_is_recorded` | F23 (positive path) |
| `test_consent_can_be_granted_and_revoked_from_the_notification_center` | F23 UI |
| `test_email_notification_respects_the_preference` | email gate |
| `test_notification_cannot_be_assigned_to_a_foreign_tenant` | tenant scope |
| `test_notification_center_only_lists_the_users_own_rows` | ownership |

---

## 2. Updated + regression suites

```
$ php vendor/bin/phpunit tests/Feature/NotificationDeliveryTest.php \
                          tests/Feature/NotificationConsentPhase8Test.php

.................                                                  17 / 17 (100%)
Time: 02:34.061, Memory: 26.00 MB
OK (17 tests, 32 assertions)
```

`NotificationDeliveryTest` (10 tests) covers: opt-in defaults, log driver honesty,
unconfigured gateway fail-closed, successful gateway → `sms_sent_at`, failed gateway,
insecure HTTP rejected, HTTP-200 rejection honoured, non-delivering mailer,
tenant inheritance, cross-tenant rejection.

---

## 3. Static gates

```
$ php artisan view:cache  → Blade templates cached successfully.
$ php -l (changed PHP)    → No syntax errors
$ php vendor/bin/pint --test → passed
```

---

## 4. Migration evidence

`2026_12_24_000001_add_sms_consent_to_users_table.php` ran as part of
`RefreshDatabase` for every test in both suites (no migration errors), confirming the
column is added cleanly on a fresh schema.

---

## 5. Summary

| Gate | Result |
|---|---|
| Phase 8 new tests | **7 / 7 PASS** (15 assertions) |
| Notification suites combined | **17 / 17 PASS** (32 assertions) |
| Blade compile | PASS |
| PHP lint | PASS |
| Pint | PASS |
| Production data touched | NONE |