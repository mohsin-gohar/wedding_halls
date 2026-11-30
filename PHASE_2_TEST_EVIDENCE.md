# PHASE 2 — Test Evidence

Environment: PHP 8.2.12, disposable `riwaj_grand_test` @ `127.0.0.1:3306`.
Nothing skipped or weakened.

---

## 1. New Phase 2 suite

```
$ php vendor/bin/phpunit tests/Feature/MultiTenantRbacPhase2Test.php

........                                                            8 / 8 (100%)
Time: 01:06.517, Memory: 24.00 MB
OK (8 tests, 18 assertions)
```

| Test | Finding |
|---|---|
| `test_enterprise_roles_match_their_canonical_permission_sets` | F2 |
| `test_vendor_owner_can_refund_like_a_tenant_owner` | F2 |
| `test_vendor_accountant_matches_accountant_capabilities` | F2 |
| `test_booking_manager_helper_recognises_spatie_assignment` | F8 |
| `test_tenant_owner_cannot_view_another_tenants_booking` | isolation |
| `test_customer_cannot_view_another_customers_booking` | isolation |
| `test_vendor_document_policy_blocks_cross_tenant_and_non_owners` | isolation |
| `test_tenant_less_staff_is_blocked_from_vendor_modules` | isolation |

---

## 2. Regression suites

```
$ php vendor/bin/phpunit tests/Feature/CrossTenantIsolationRegressionTest.php
...........                                                       11 / 11 (100%)
OK (11 tests, 28 assertions)

$ php vendor/bin/phpunit tests/Feature/EnterpriseRemediationAuditTest.php \
                          tests/Feature/CrossTenantIsolationRegressionTest.php
..................                                                  18 / 18 (100%)
OK (18 tests, 66 assertions)

$ php vendor/bin/phpunit tests/Feature/PortalRoutesTest.php \
                          tests/Feature/TenantPrivacyAndSecurityAuditTest.php \
                          tests/Feature/SaaSTenantIsolationAndWorkflowTest.php
................                                                    16 / 16 (100%)
OK (16 tests, 100 assertions)

$ php vendor/bin/phpunit tests/Unit
Tests: 21, Assertions: 61, Errors: 1   (pre-existing P1-01 TenantBrandTest only)
```

---

## 3. Static gates

```
$ php -l app/Support/PermissionMatrix.php      → No syntax errors
$ php -l app/Models/User.php                   → No syntax errors
$ php vendor/bin/pint --test                   → {"tool":"pint","result":"passed"}
```

---

## 4. Role-parity measurement (evidence for F2)

```
== ROLE_TENANT_OWNER vs ROLE_VENDOR_OWNER ==
  only in ROLE_TENANT_OWNER (0):
  only in ROLE_VENDOR_OWNER (0):
== ROLE_MANAGER vs ROLE_VENDOR_MANAGER ==
  only in ROLE_MANAGER (0):
  only in ROLE_VENDOR_MANAGER (0):
== ROLE_ACCOUNTANT vs ROLE_VENDOR_ACCOUNTANT ==
  only in ROLE_ACCOUNTANT (0):
  only in ROLE_VENDOR_ACCOUNTANT (0):
== ROLE_CHEF vs ROLE_CATERING_STAFF ==
  only in ROLE_CHEF (0):
  only in ROLE_CATERING_STAFF (0):
```

(Before the fix these showed 1–2 drifted permissions per pair.)

---

## 5. Summary

| Gate | Result |
|---|---|
| Phase 2 new tests | **8 / 8 PASS** (18 assertions) |
| Cross-tenant suite | **11 / 11 PASS** (28 assertions) |
| Enterprise + cross-tenant | **18 / 18 PASS** (66 assertions) |
| Tenant/security suites | **16 / 16 PASS** (100 assertions) |
| Unit | 21 tests, 1 pre-existing error (P1-01) |
| Pint | PASS |
| Production data touched | NONE |