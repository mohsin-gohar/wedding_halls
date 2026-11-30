# PHASE 2 — Multi-Tenant Isolation & RBAC

**Phase:** 2 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

---

## 1. Scope covered

Role model (Super Admin, Tenant/Vendor Owner, Manager, Accountant, Chef, Front Desk,
Floor/Service Staff, Photographer, Inventory/HR Manager, Customer), Spatie + legacy
string-role reconciliation, tenant ownership on models/policies/middleware, cross-tenant
reads/writes, finance isolation, tenant-less accounts, impersonation surface.

---

## 2. Files reviewed

| File | Status |
|---|---|
| `app/Support/PermissionMatrix.php` | REVIEWED (full, 457 lines) |
| `app/Support/TenantAccess.php` | REVIEWED |
| `app/Http/Middleware/EnsureTenantStaff.php` | REVIEWED (full) |
| `app/Http/Middleware/EnsurePortalRole.php` | REVIEWED (Phase 1 context) |
| `app/Http/Middleware/EnsureActiveAccount.php` | REVIEWED (full) |
| `app/Models/User.php` | REVIEWED (role helpers + casts) |
| `app/Models/Tenant.php` | REVIEWED |
| `app/Policies/BookingPolicy.php` | REVIEWED (full) |
| `app/Policies/VendorDocumentPolicy.php` | REVIEWED (full) |
| `app/Policies/*` (6 more) | REVIEWED (signatures + tenant checks) |
| `tests/Feature/CrossTenantIsolationRegressionTest.php` | REVIEWED + fixed fixture |
| `tests/Unit/PermissionMatrixLeastPrivilegeTest.php` | REVIEWED (passes) |
| `tests/Unit/PublicPageLockedContextTest.php` | REVIEWED + updated |

---

## 3. Findings

### F2 — Enterprise role permission drift — **CONFIRMED, FIXED**
Measured with `permissionsForRole()` diffs:

| Canonical | Enterprise | Drift found |
|---|---|---|
| `ROLE_TENANT_OWNER` | `ROLE_VENDOR_OWNER` | `payments.refund` missing on vendor owner |
| `ROLE_ACCOUNTANT` | `ROLE_VENDOR_ACCOUNTANT` | `inventory.view` missing; `staff.attendance` extra |
| `ROLE_CHEF` | `ROLE_CATERING_STAFF` | `dashboard.view` extra |
| `ROLE_MANAGER` | `ROLE_VENDOR_MANAGER` | none |

Impact: a vendor owner could not issue refunds while a tenant owner could; the vendor
accountant had HR attendance rights the accountant role does not.

Fix: enterprise sets aligned to canonical (owner `+payments.refund`; vendor accountant
`+inventory.view`, `-staff.attendance`; catering staff `-dashboard.view`). Verified 0 diff
for all four pairs.

### F8 — Booking-manager helper inconsistency — **CONFIRMED, FIXED**
- **Location:** `app/Models/User.php::isBookingManager()`
- **Evidence:** `return $this->role === 'ROLE_BOOKING_MANAGER';` — unlike `isFrontDesk()`,
  `isManager()`, `isAccountant()` which use `isRoleFamily()` (role column **or** Spatie
  assignment). A Spatie-assigned `ROLE_BOOKING_MANAGER` with a different `role` column
  value was not recognised, so `portalHomeRoute()` could misroute them.
- **Fix:** `return $this->isRoleFamily('ROLE_BOOKING_MANAGER');`

### P2-04 — In-memory `status` drift vs DB default — **CONFIRMED, FIXED**
- **Evidence:** `users.status` has `default('ACTIVE')`, but `User::create([...])` without
  `status` returns a model whose in-memory `status` is `null`. `EnsureActiveAccount`
  then treats the account as inactive and redirects to login. This broke 2 pre-existing
  tests (`CrossTenantIsolationRegressionTest`, `EnterpriseRemediationAuditTest`) and
  would affect any of the 43 fixtures that omit `status`.
- **Fix:** `protected $attributes = ['status' => 'ACTIVE'];` on `User`, mirroring the
  column default. Explicit values (e.g. `PENDING`) still win.

### P3-04 — Test fixture drift (same root cause)
- `CrossTenantIsolationRegressionTest` employee/colleague fixtures now set `status` explicitly.
- `PublicPageLockedContextTest` updated for the Phase 1 `foundRsvp` → `foundRsvpId` rename.

---

## 4. Verified correct (no change)

| Control | Evidence |
|---|---|
| Tenant-less staff blocked | `EnsureTenantStaff` → 403 |
| Customers isolated to portal | `EnsureTenantStaff` redirects to `customer.dashboard` |
| Super Admin global oversight | explicit bypass |
| Policy tenant scoping | `BookingPolicy::view/update/cancel`, `VendorDocumentPolicy` compare `tenant_id` |
| Customer ownership | `BookingPolicy::view` compares `customer_id` |
| Least-privilege matrix | `PermissionMatrixLeastPrivilegeTest` green |
| Role aliases | `ROLE_ALIASES` + `roleFamily()` consistent |
| Locked public models | `PublicPageLockedContextTest` green |
| Tenant suspension | `TenantAccess::isLocked` + `EnsureSubscriptionActive` |

---

## 5. Phase 2 completion

| Criterion | Status |
|---|---|
| Roles audited | DONE |
| Matrix reconciled (Spatie + legacy) | DONE |
| Ownership on models/policies | VERIFIED |
| Cross-tenant read/write/delete tests | DONE (11-test suite green) |
| Finance isolation | VERIFIED (policy + tenant scope) |
| Customer/guest permissions | VERIFIED |
| Tenant-less behaviour | VERIFIED |
| Regression tests | DONE (8 new tests) |

**Phase 2 status: COMPLETE** — F2 + F8 fixed, P2-04 fixed, 0 new P0/P1.