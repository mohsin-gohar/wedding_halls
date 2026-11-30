# PHASE 2 — Fixes

No tenant-isolation rule was relaxed. No migration, seeder, route or policy signature changed.

---

## 1. F2 — Enterprise role permission parity

`app/Support/PermissionMatrix.php`

```php
// ROLE_VENDOR_OWNER — parity with ROLE_TENANT_OWNER
'payments.view', 'payments.record', 'payments.verify', 'payments.refund',

// ROLE_VENDOR_ACCOUNTANT — parity with ROLE_ACCOUNTANT
'dashboard.view',
'bookings.view', 'service-bookings.view',
...
'reports.view', 'reports.financial', 'reports.export',
'inventory.view',            // added
// staff.attendance removed (least privilege)

// ROLE_CATERING_STAFF — parity with ROLE_CHEF
'kitchen.view', 'kitchen.manage', 'inventory.view',
'bookings.view', 'service-bookings.view',
// dashboard.view removed
```

Verification (all four pairs, 0 differences):

```
ROLE_TENANT_OWNER  vs ROLE_VENDOR_OWNER      only-canonical=0  only-enterprise=0
ROLE_MANAGER       vs ROLE_VENDOR_MANAGER    only-canonical=0  only-enterprise=0
ROLE_ACCOUNTANT    vs ROLE_VENDOR_ACCOUNTANT only-canonical=0  only-enterprise=0
ROLE_CHEF          vs ROLE_CATERING_STAFF    only-canonical=0  only-enterprise=0
```

---

## 2. F8 — Booking-manager helper

`app/Models/User.php`

```php
public function isBookingManager(): bool
{
    return $this->isRoleFamily('ROLE_BOOKING_MANAGER');
}
```

---

## 3. P2-04 — Model status default mirrors the column

`app/Models/User.php`

```php
protected $attributes = [
    'status' => 'ACTIVE',
];
```

---

## 4. Test corrections (fixtures only, no assertion weakened)

| File | Change |
|---|---|
| `tests/Feature/CrossTenantIsolationRegressionTest.php` | employee/colleague fixtures set `status => ACTIVE` |
| `tests/Unit/PublicPageLockedContextTest.php` | `foundRsvp` → `foundRsvpId` (Phase 1 rename) |
| `tests/Feature/MultiTenantRbacPhase2Test.php` | NEW — 8 tests |

---

## 5. Files changed

| File | Change |
|---|---|
| `app/Support/PermissionMatrix.php` | F2 |
| `app/Models/User.php` | F8, P2-04 |
| `tests/Feature/CrossTenantIsolationRegressionTest.php` | fixture |
| `tests/Unit/PublicPageLockedContextTest.php` | rename |
| `tests/Feature/MultiTenantRbacPhase2Test.php` | NEW |

---

## 6. Deliberately NOT changed

- No policy relaxed; no tenant scope removed.
- No new role, no permission added beyond canonical parity.
- No migration / seeder / route change.
- No CI change.