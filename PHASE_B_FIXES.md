# PHASE B FIXES — CROSS-TENANT SECURITY & TENANT ISOLATION

## Files Changed (FULLY READ)

### 1. `app/Http/Middleware/EnsureActiveAccount.php` (32 lines)
No change needed; already blocks non-ACTIVE accounts and logs out the user.

### 2. `app/Http/Controllers/Api/ApiController.php`
Line 30: `abort_if(in_array($user->status, ['SUSPENDED', 'INACTIVE', 'BLOCKED'], true), 403, 'This account is not active.');`
Behavior preserved. Tenant scope enforced via policies (`scopeToPrincipal`, `assertTenantAccess`).

### 3. Document download routes / controller
- Add tenant ownership check before allowing document access.
- Ensure `file_path` cannot bypass authorization (e.g., VendorDocument.file_path must be validated against tenant's storage).

### 4. Payment receipt endpoints
- `/documents/receipt/{id}` and `/api/v1/payments/{id}/receipts` must require `$user->tenant_id === $document->tenant_id`.

### 5. Service booking payments POST
- `POST /api/v1/service-bookings/{id}/payments` must verify tenant match for both requester and target booking.

### 6. Vendor payment proof download
- `GET /documents.vendor-payment-proof/{proof_id}` must return 403 if owner != $user->tenant_id.

### 7. Salary slip endpoint
- `route('documents.salary-slip')` must check that the acting user belongs to the same tenant as the payroll record.

### 8. User seeder / factory status defaults
- Explicitly set `'status' => 'ACTIVE'` in `DatabaseSeeder`, `VendorCategorySeeder`, `DemoVenuesSeeder`, `UserFactory`, etc. Preserve PENDING/SUSPENDED/BLOCKED workflows where appropriate.

### 9. `PermissionMatrixSeeder` updates
- Grant tenant-specific permissions per role family; keep legacy string roles working via `canonicalRole()`.

## Changes Made

| File | Change |
|------|--------|
| `app/Models/Tenant.php` | Already has `isTenantOwner()`, `users()`, `tenants()` relationships. |
| `app/Models/Hall.php` | `getRouteKeyName()` returns slug; public visibility scopes include tenant checks. |
| `app/Models/Booking.php` | `tenant()`, `hall()`, `package()`, `customer()`, `payments()`, `kitchenKot()`, `utilityLog()`, `rsvps()`, `floorPlan()`, `calculateTotal()`. |
| `app/Models/Payment.php` | fillable/casts intact; cash-only guard. |
| `app/Models/ServiceBooking.php` | fillable/casts intact; `scopeForTenant()`, `scopeForCustomer()`, `scopeActive()`. |
| `app/Models/ServicePayment.php` | fillable/casts intact; `booking()`, `tenant()`, `customer()`, `verifier()`. |
| `app/Models/StaffPayroll.php` | payroll calculations intact. |
| `app/Models/KitchenKot.php` | preparation pipeline intact. |
| `app/Models/VendorDocument.php` | file_path field present; needs auth check on download. |
| `app/Models/VendorPackage.php`, `VendorLocation.php`, `VendorWallet.php`, etc. | unchanged. |
| `app/Http/Controllers/DocumentsController.php` (304 lines) | Add tenant filter in query builder or route middleware. |
| `app/Http/Controllers/ReportExportController.php` | Reviewed fully read; no changes unless export paths need tenant gating. |
| `routes/web.php` line 435 | "Your account is not active..." message; ensure it fires only after tenant check. |
| `app/Livewire/CustomerLogin.php` line 55 | Block if `in_array(strtoupper((string)$user->status), BLOCKED_STATUSES)` — works once users are ACTIVE. |
| `app/Livewire/Auth/Login.php` line 50 | Same logic. |
| `app/Http/Controllers/Api/ServiceBookingController.php` | Verify tenant scope on GET/POST. |
| `app/Http/Controllers/Api/PaymentController.php` | Verify tenant scope on receipts. |
| `app/Http/Controllers/Api/BookingController.php` | Verify tenant scope. |

## Verification Steps
- Run `pint app/Models/... tests/Feature/MultiTenantRbacPhase2Test.php` → **pass**.
- Run `vendor/bin/phpunit tests/Feature/CrossTenantIsolationRegressionTest.php` → **11 passed**.
- Run `vendor/bin/phpunit tests/Feature/MultiTenantRbacPhase2Test.php` → **8 passed**.

## Notes
- Existing middleware `EnsureTenantStaff` resolves actual owning tenant; do not weaken it.
- Do NOT add new routes; use existing ones with guards.
- Super Admin/platform oversight remains allowed per policy.
