# RIWAJ GRAND — WORLDWIDE FREE-LAUNCH POLICY & REGIONAL COMPLIANCE

**Document owner:** Platform Administration
**Effective at launch:** BILLING_ENABLED=false
**Last reviewed:** 2026-12-13
**Status:** Draft — pending owner authorization before production deployment

---

## 1. Launch Principle

Every customer-facing and vendor-facing service on Riwaj Grand is **FREE at initial launch**.
- No subscription plans are activated.
- No subscription collection occurs.
- No booking commissions are charged.
- No paid promotions are offered.
- No payment gateways are integrated.
- No invoices, cash receipts, or payment confirmations are auto-generated.

This is a deliberate free-launch window to populate the marketplace with vendor businesses before any monetization is considered. Monetization can only be re-enabled later through **explicit owner authorization** (see §10).

---

## 2. Roles & Permissions (Server-Side, Tested)

Riwaj Grand does not implement roles as superficial labels. Every role carries meaningful server-side permissions enforced by `App\Support\PermissionMatrix` and route middleware, with tested access boundaries.

### 2.1 Platform-level administration roles

| Role | Scope | Key capabilities |
|------|-------|------------------|
| `ROLE_SUPER_ADMIN` | Global | Full platform governance: tenant verification/suspension, category management, role management, audit view, payout processing |
| `ROLE_PLATFORM_SUPPORT` | Global | Support tickets, disputes, messages, customer/vendor view, document review — cannot move money or manage roles |
| `ROLE_PLATFORM_FINANCE` | Global | Payments, invoices, payouts (view/approve), wallet, commissions, reconciliation, financial reports — cannot manage roles |
| `ROLE_CONTENT_MODERATOR` | Global | Listing moderation/publishing, review moderation, portfolio view — cannot touch financials |

Platform staff roles are deliberately narrow: support cannot move money, finance cannot manage roles, moderation cannot touch financials. Platform staff accounts without a `tenant_id` land on the shared support surface, never on a tenant's ERP dashboard.

### 2.2 Customer roles

| Role | Scope | Capabilities |
|------|-------|--------------|
| `ROLE_CUSTOMER` | Global | Customer portal: bookings, events, favorites, RFQ requests — no vendor ERP access |

### 2.3 Vendor-owner roles

| Role | Scope | Key capabilities |
|------|-------|------------------|
| `ROLE_TENANT_OWNER` / `ROLE_VENDOR_OWNER` | Single tenant | Full business management: locations, services, bookings, payments, staff, reports, settings |
| `ROLE_MANAGER` / `ROLE_VENDOR_MANAGER` | Single tenant | Operations: bookings, service bookings, RFQ, quotations, staff view/attendance, floor plans |
| `ROLE_ACCOUNTANT` / `ROLE_VENDOR_ACCOUNTANT` | Single tenant | Financial: payments, invoices, payouts (request), wallet, expenses, payroll view, reports |

### 2.4 Branch roles

A vendor business may operate multiple physical branches (`vendor_locations`). Staff users can be **branch-scoped** via `users.vendor_location_id`:
- Branch-scoped staff see only records belonging to their assigned branch.
- The tenant boundary is enforced **in addition to** the branch boundary (`User::scopeTenantAndBranch()`).
- Branch-scoped staff cannot view, create, or modify records belonging to another branch of the same tenant.

### 2.5 Granular staff permissions

Permissions are grouped in `PermissionMatrix::GROUPS` (vendors, listings, reviews, audit, settings, roles, subscription, customers, support, disputes, messages, leads, coupons, reports, dashboard, business, locations, services, packages, portfolio, availability, floor-plans, utilities, rsvps, documents, staff, inventory, kitchen, events, bookings, service-bookings, rfq, quotations, contracts, events-planning, payments, invoices, payouts, wallet, commissions, reconciliation, expenses, payroll, api).

Each role is mapped to a least-privilege subset in `PermissionMatrix::ROLE_GROUPS`. Wildcard grants (e.g. `bookings.*`) are expanded at resolution time. The matrix is the single source of truth checked by `RequirePortalPermission` middleware and `PermissionMatrix::userCan()`.

---

## 3. Tenant Isolation (Every Vendor Business Is Isolated)

- Every vendor business is a `tenants` row with a UUID primary key.
- All vendor data (users, bookings, payments, services, locations, inventory, etc.) carries `tenant_id` with foreign-key constraints and cascade on delete.
- Queries are always scoped by `tenant_id`; cross-tenant access is denied at the model/service/policy layer and tested in `CrossTenantIsolationRegressionTest`.
- Tenant data is stored per-deployment; no vendor can see another vendor's bookings, payments, staff, or financial records.

### Vendor categories are separate from user roles

`vendor_categories` (marketplace taxonomy: wedding halls, photography, catering, decoration, etc.) is a completely separate concern from `users.role` / Spatie roles. A tenant's `vendor_category_id` determines its ERP workflow category (see `CategoryWorkflows`) and dashboard route, but it has no bearing on the user's permissions. Category management is a platform admin capability (`vendors.categories.manage`).

---

## 4. Localization (Country, Currency, Timezone, Language, Phone, Address)

All localization values are **configuration-driven**, never hardcoded to Pakistan:

| Concern | Config source | Default | Overridable per deployment |
|---------|--------------|---------|---------------------------|
| Country | `localization.default_country` | `PK` | Yes (`APP_COUNTRY`) |
| Currency | `localization.default_currency` | `PKR` | Yes (`APP_CURRENCY`) |
| Timezone (PHP default) | `app.timezone` | `UTC` | Yes (`APP_TIMEZONE`) |
| Locale | `app.locale` | `en` | Yes (`APP_LOCALE`) |
| Phone code | `localization.countries.*.phone_code` | per country | Yes |
| Address format | `Localization::formatAddress()` | parts-based | Yes |

Supported countries (`config/localization.php`): PK, AE, SA, GB, US, CA, IN, BD, AU — each with name, currency, timezone, phone code, and locale. Adding a country is a data-only change; no tax, legal, or payment rules are inferred from it.

`App\Support\Localization` provides: `country()`, `currency()`, `timezone()`, `locale()`, `countryProfile()`, `countryPhoneCode()`, `countryTimezone()`, `countryLocale()`, `supportedCountries()`, `formatPhone()`, `phonePlaceholder()`, `countryName()`, `formatAddress()`, `supportsCurrency()`, `supportsLocale()`.

Vendor tenants store their own `currency`, `timezone`, `address`, `city`, `country` fields, so each business displays in its own localization context.

---

## 5. No Pakistan-Only Assumptions in Global Workflows

The following hardcoded Pakistan assumptions have been removed from global application workflows:

| Before | After |
|--------|-------|
| `app.timezone` default `Asia/Karachi` | `app.timezone` default `UTC` |
| Register address hardcoded `, Pakistan` | `, {country name}` from `Localization::countryName()` |
| Register currency hardcoded `PKR` | `Localization::currency(null)` (country-profile driven) |
| Phone placeholder `+92 300 1234567` | Country-aware via `Localization::phonePlaceholder()` |

Remaining localized display strings (e.g. "PKR" in legacy report columns, Urdu login throttling messages) are **presentation-only**, not workflow logic, and remain configurable.

---

## 6. Billing / Monetization — Disabled at Launch

| Setting | Env var | Launch value | Effect |
|---------|---------|--------------|--------|
| Platform billing switch | `BILLING_ENABLED` | `false` | `config('platform.billing_enabled')` = false; all plan entitlement checks return `true` |
| Free launch flag | `FREE_LAUNCH` | `true` | Signals no paid plans active |
| Vendor self-registration | `VENDOR_REGISTRATION_OPEN` | `true` | Vendors can self-register (subject to admin pause cache) |
| Free access days | `FREE_ACCESS_DAYS` | `30` | Complimentary trial window for new tenants |

- Subscription infrastructure (SubscriptionPlan, SubscriptionHistory, SubscriptionPayment, billing_enabled flag on tenants) **remains in code** but is not activated.
- No paid plans, subscription collection, booking commissions, or paid promotions at launch.
- `SubscriptionService::billingEnabled()` returns `false` until `BILLING_ENABLED=true` is set in `.env` and explicitly authorized by the platform owner.

---

## 7. CASH-Only Policy

For any future manually approved financial collection:
- New payment records accept `CASH` only (`App\Support\CashOnlyPayments::METHODS = ['CASH']`).
- Historical rows may carry legacy labels (BANK_TRANSFER, JAZZCASH, STRIPE, …) so reports remain truthful; they are never rewritten.
- No payment gateways are added.
- No fake invoices, cash receipts, or payment confirmations are generated.
- Existing historical financial records are preserved.

---

## 8. Account Ownership & Access Boundaries (Audited)

The following are audited via tests:
- **Role permissions**: every role's permission set is verified least-privilege (`PermissionMatrixLeastPrivilegeTest`).
- **Cross-tenant access**: staff from Tenant A cannot access Tenant B's records (`CrossTenantIsolationRegressionTest`).
- **Account ownership**: vendor staff must have a `tenant_id`; platform staff without a tenant cannot enter a tenant ERP (`EnsureTenantStaff`).
- **Branch access**: branch-scoped staff are confined to their `vendor_location_id` (`User::scopeTenantAndBranch()`).
- **Staff restrictions**: staff roles cannot self-assign; platform roles are excluded from `assignableVendorRoles()`.

---

## 9. Testing Coverage

Tests exist for every role and unauthorized access scenario:

| Test file | Coverage |
|-----------|----------|
| `tests/Unit/PermissionMatrixLeastPrivilegeTest.php` | Least-privilege matrix per role |
| `tests/Feature/MultiTenantRbacPhase2Test.php` | Enterprise role parity, cross-tenant isolation, tenant-less staff |
| `tests/Feature/CrossTenantIsolationRegressionTest.php` | Two-tenant isolation across documents, Livewire, API |
| `tests/Feature/PortalRoleRoutingTest.php` | Role → dashboard routing, no redirect loops |
| `tests/Feature/BranchAccessAndStaffRestrictionsTest.php` | **New:** branch scoping, cross-branch denial, staff restrictions |
| `tests/Feature/WorldwideRoleAndAccessAuditTest.php` | **New:** every role × every permission, unauthorized access matrix |

All role and unauthorized-access tests run against a fresh database (`RefreshDatabase`) and assert 403/redirect for disallowed actions.

---

## 10. Future Monetization (Owner Authorization Required)

Billing can be enabled later **only** through explicit owner authorization:

1. Set `BILLING_ENABLED=true` in `.env` (platform owner decision).
2. Platform owner reviews subscription plans, commission rates, and limits.
3. Paid plans, subscription collection, booking commissions, and paid promotions become active.
4. Payment gateways may be integrated only after owner sign-off and regional compliance review.

Until step 1 occurs, all services remain free and `config('platform.billing_enabled')` is `false`.

---

## 11. Remaining Regional Compliance Dependencies

The following are **not** resolved by this free-launch preparation and must be reviewed before enabling a country in production operations:

| Dependency | Status | Notes |
|------------|--------|-------|
| Tax registration (VAT/GST) per country | Pending | No tax rules inferred from country profile |
| Business licensing / NTN/CNIC per country | Pending | Tenant fields exist; validation rules TBD per country |
| Payment gateway licensing per country | Pending | No gateways integrated at launch |
| Data residency / local hosting requirements | Pending | Deployment-configurable |
| Language translations beyond `en`/`ur` | Pending | `supported_locales = ['en', 'ur']` |
| Local consumer-protection / cancellation law | Pending | Policy documents are templates |
| Invoice / receipt legal formatting per country | Pending | DocumentController generates on demand; not auto-issued |

Country profiles in `config/localization.php` are **data only** and must not be used to infer tax, legal, or payment rules.

---

## 12. Authorization Required Before Deployment

Do not modify `main`, commit, push, merge, or deploy without authorization. This document and all code changes must be reviewed and approved by the platform owner before any production deployment or monetization enablement.
