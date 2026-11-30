# PHASE 1 — Test Evidence

Environment: PHP 8.2.12, MySQL/MariaDB `riwaj_grand_test` @ `127.0.0.1:3306` (disposable).
No test was skipped, weakened or suppressed.

---

## 1. New regression suite

```
$ php vendor/bin/phpunit tests/Feature/AuthenticationHardeningPhase1Test.php

............                                                      12 / 12 (100%)
Time: 05:33.402, Memory: 26.00 MB
OK (12 tests, 32 assertions)
```

Coverage map:

| Test | Finding |
|---|---|
| `test_demo_credentials_are_not_rendered_in_production` | F14 |
| `test_demo_credentials_remain_available_outside_production` | F14 (no over-blocking) |
| `test_customer_login_page_also_hides_demo_credentials_in_production` | F14 |
| `test_two_factor_session_flag_must_match_the_authenticated_user` | F11 |
| `test_two_factor_session_flag_for_the_same_user_allows_access` | F11 (no lockout) |
| `test_reenrolment_without_the_current_password_is_rejected` | F10 |
| `test_reenrolment_with_the_correct_password_rotates_the_secret` | F10 (legit path) |
| `test_recovery_code_is_single_use` | F12 |
| `test_unknown_recovery_code_does_not_mutate_stored_codes` | F12 |
| `test_rsvp_lookup_never_renders_private_invitation_details` | F13 |
| `test_rsvp_lookup_stores_only_the_id_client_side` | F13 |
| `test_rsvp_submission_still_persists_for_the_verified_guest` | F13 (feature intact) |

---

## 2. Regression: existing authentication suites

```
$ php vendor/bin/phpunit tests/Feature/AuthenticationSecurityRegressionTest.php \
                          tests/Feature/CustomerSaasHardeningRegressionTest.php

............                                                      12 / 12 (100%)
Time: 03:24.414, Memory: 26.00 MB
OK (12 tests, 55 assertions)
```

---

## 3. Static gates

```
$ php -l app/Livewire/Auth/TwoFactorAuthComponent.php
No syntax errors detected

$ php -l app/Http/Middleware/TwoFactorAuth.php
No syntax errors detected

$ php -l app/Livewire/PublicGuestRsvp.php
No syntax errors detected

$ php artisan view:cache
INFO  Blade templates cached successfully.

$ php vendor/bin/pint --test
{"tool":"pint","result":"passed"}
```

---

## 4. Summary

| Gate | Result |
|---|---|
| New Phase 1 tests | **12 / 12 PASS** (32 assertions) |
| Existing auth regression | **12 / 12 PASS** (55 assertions) |
| PHP lint | PASS |
| Blade compile | PASS |
| Pint | PASS |
| Test DB | disposable `riwaj_grand_test` only |
| Production data touched | NONE |