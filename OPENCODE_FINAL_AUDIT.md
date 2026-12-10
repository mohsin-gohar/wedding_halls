# OPENCODE_FINAL_AUDIT

**Independent final audit of Riwaj Grand** · **Date:** 2026-12-10
**Branch:** `audit/riwaj-grand-completion` · **HEAD:** `e332a2d2bc9e6aa0298994b8321a7f6cef3439fd` · **`main` untouched (not checked out, not modified)**
**Working tree:** 124 changed entries (73 modified, 4 deleted QA scratch, 47 untracked) preserved · **No commit, push, merge, deploy**

**Final decision: NO-GO for production deployment · CONDITIONAL GO for local verification / demo / staging rehearsal.**

This audit was performed by inspecting source, migrations, services, policies, routes, views and tests directly, and by executing the affected suites on MySQL 8.4.9 (`riwaj_grand_test`). Earlier agent reports were treated as claims, not evidence. Test counts are in `OPENCODE_TEST_EVIDENCE.md`.

---

## 1. What was independently verified

### 1.1 RFQ stack (critical)
The RFQ implementation had **verified architectural and schema inconsistencies**:
- two migrations both creating `rfqs` (the newer one untracked and unconditional → `migrate:fresh` failure),
- `RFQService`/`RFQPolicy` referencing non-existent columns/relations (`customer_id`, `vendorCategory->tenant_id`, `tenants.user_id`, `Tenant::isActive()`), a missing `VendorCategory` import and a missing `RFQBid::isPending()`,
- API `RFQController` using unimported `RFQ`/`RFQBid` types and a non-existent `customer` relation,
- "award" that never persisted an award, no transactions/locks, no routes.

After the repair: canonical schema (`client_id`, `tenant_id`, uppercase statuses, `rfq_targets.tenant_id`), additive status enum reconciliation, `awarded_bid_id` single-award mutex, row-locked transactional transitions, authenticated API routes, and `RFQApiWorkflowTest` (4 tests) covering the complete lifecycle, double-award prevention, cancellation, ownership/tenant isolation and guest 401. **Verified PASS.** Remaining RFQ-adjacent product gap: multi-vendor targeting UI (schema supports it).

### 1.2 Financial integrity
Verified in source and by execution:
- **Service commission reversal on a fully paid cancellation** was missing; now recorded proportionally in `service_bookings.commission_reversed_amount` with a `SERVICE_COMMISSION_REVERSED` audit event and earned-commission reduction (`ServiceSettlementIntegrityTest` PASS).
- **`VendorPayout.service_booking_id`** existed in the table and was passed to `create()`, but was not fillable and had no relation → the linkage was silently dropped. Fixed and asserted (`ServiceSettlementIntegrityTest` PASS).
- **`netPlatformRevenue`** previously subtracted *accrual* reversals from *collected cash*. Corrected to actual verified cash only (`subscriptionCollected + commissionCollected`). 
- **Commission collections** now write append-only audit events and support a reasoned reversal (VERIFIED → REVERSED) with tenant-scoped reference uniqueness (`CommissionCollectionsTest` 7 tests PASS).
- **Hall commission** accrual, proportional refund reversal, cancellation exclusion and monthly/category reporting verified (`HallBookingCommissionTest` PASS).
- Cash-only: no gateway was reintroduced; `CashOnlyPaymentTest`, `StrictCashOnlyEnforcementTest` remain green.

### 1.3 Subscriptions and entitlements
- `trial_ends_at` is now set at registration from the plan's `trial_days` (fallback `FREE_ACCESS_DAYS`), with pre-registration disclosure.
- Vendor portal implemented (`/account/subscription`): CASH renewal request (stays PENDING), cancellation at period end, resume, payment history.
- Expiry/grace in-app notifications are now emitted (best effort; they never roll back a committed transition).
- `planAllows()` enforces `has_kitchen_kot`, `has_accounting_reports`, `has_custom_domain` when billing is enabled; no plan or free launch stays unrestricted (backward compatible). `PlanEntitlementEnforcementTest` (4 tests) PASS.
- `BILLING_ENABLED` is enforced in `SubscriptionService::renewSubscription` and in the AdminDashboard Livewire actions, not only in Blade.

### 1.4 Marketplace, SEO, legal, roles
- Marketplace: 14 DB-driven categories + 83 subcategories, search/filter/sort, verified-only filter, quote request, direct booking, reviews, portfolios, packages, responsive profiles; customer quotation rejection added.
- SEO: vendor/venue metadata, canonical, OG, sitemap, robots, `EventVenue` JSON-LD, city + city/category landing pages with `LocalBusiness`/`BreadcrumbList`; a real pre-existing Blade `@context` directive collision was found and fixed.
- Legal: Terms, Privacy, Cancellation plus new Vendor Agreement, Commission Policy, Subscription Terms and Customer Booking Terms; each marked as requiring owner/legal review.
- 21 roles and the 116-permission matrix are present with server-side authorization (`RequirePortalPermission`, policies, `tenant.staff`, `super.admin`).

### 1.5 Vendor category matrix (condensed)

| Category | Listing/registration | Booking/quote | Category ERP | Verdict |
|---|---|---|---|---|
| Wedding Halls | Yes | Yes | Full hall ERP | **Substantially complete** |
| Photography | Yes | Yes | Read-only dashboard | **Partial** |
| Catering | Yes | Yes | Read-only dashboard + shared kitchen | **Partial** |
| Decoration | Yes | Yes | Read-only dashboard | **Partial** |
| Beauty & Bridal | Yes | Yes | Read-only dashboard | **Partial** |
| Wedding Planners | Yes | Yes | Read-only dashboard + customer events | **Partial** |
| Transport & Fleet | Yes | Yes | `CarFleet` schema only | **Partial** |
| Entertainment | Yes | Yes | None specific | **Shared only** |
| Invitations & Printing | Yes | Yes | None specific | **Shared only** |
| Clothing & Fashion | Yes | Yes | None specific | **Shared only** |
| Equipment Rentals | Yes | Yes | None specific | **Shared only** |
| Cakes & Desserts | Yes | Yes | None specific | **Shared only** |
| Travel & Hospitality | Yes | Yes | None specific | **Shared only** |
| Event Services | Yes | Yes | None specific | **Shared only** |

No category is called complete merely because it appears in a dropdown.

### 1.6 MCP
Server card, modern `initialize`/`server/discover`, tools list/call, header validation and server info are verified by `PublicAgentReadinessTest` (9 tests PASS). **No real MCP client connection test was run**, so it is not claimed "operational" for external clients.

---

## 2. Status classification

**Implemented and verified**
- RFQ schema reconciliation, model alignment, API workflow, single award, isolation.
- Service commission reversal, payout linkage, net platform revenue, commission collection audit/reversal, hall commission reporting.
- Plan entitlement gates for kitchen/reporting/white-label (billing-enabled), subscription portal, trial disclosure, expiry notifications.
- Verified-only filter, customer quote rejection, city/category SEO pages, new legal documents, MCP protocol fixes, `@context` collision fix.

**Implemented but not fully verified**
- Full 14-category ERP depth (shared modules work; category-specific workflows are partial/absent).
- Multi-vendor single RFQ (schema supports many targets; no UI to target many at once).
- `max_monthly_bookings` has a concurrency edge (checked before final insert).
- Hall commission is a receivable ledger; it is not withheld from hall payouts or reconciled against a platform cash account.

**Partially implemented**
- Customer event planning (multiple events, checklist, budget basic; no single wedding with multiple functions, budget line items or template checklists).
- Referral/lead attribution, vendor recruitment funnel, comparison/favorites/availability.
- Remaining entitlement enforcement (`has_whatsapp_automation`, `support_level`, separate `max_employees`, hall portfolio limit).
- Subscription proration and persisted `PAYMENT_PENDING`/`RENEWAL_REQUESTED` states.

**Not implemented**
- E-signatures, central inbox, QuickBooks export, workflow automation, event insurance, gift registry, ticketing, call logging, tour scheduling, native mobile apps, couple wedding website.

**Blocked by environment or external owner**
- Domain/DNS/TLS, staging/production, SMTP, WhatsApp, Redis, ClamAV, monitoring delivery, off-site backups, external pentest/load test, Docker, Lighthouse, Firefox/WebKit, full-suite single shot (>60 min command cap).

**Optional / out of scope**
- The "not implemented" list above is optional product scope pending owner approval, not a security failure.

---

## 3. Completion percentages (evidence-based)

Denominator: the explicitly required capabilities in the master prompt, weighted equally per capability; a capability scores 1 only with working code + automated test + no known blocker; 0.5 when partial. Documentation and file counts are not counted.

| Area | % | Basis |
|---|---|---|
| Core hall platform | 90 | Hall ERP, bookings, shifts, documents, payslips, CSV/PDF exports all verified |
| Multi-vendor marketplace | 58 | 14 categories, filters, verified filter, reject quote, RFQ API; missing multi-vendor UI, comparison, favorites, availability |
| Customer experience | 74 | Events, shortlist, quotes, receipts, payments, support, rejection; missing multi-function wedding, budget line items, templates |
| Vendor ERP | 50 | Shared ERP + finance + payout linkage; only halls have dedicated workflows |
| Commercial monetization | 74 | 5 tiers + commission engine + collections + billing gate + portal + entitlements (3 new); missing some entitlements, proration, referrals |
| Super Admin | 80 | Revenue console, collections, plans, vendors, payouts, moderation; a few reporting dimensions remain |
| Financial integrity | 90 | Verified defects fixed + regression-tested; hall commission collection + concurrency edge remain |
| Security | 85 | Local suites green; external pentest not run |
| SEO | 75 | Strong metadata/schema/landing pages; new legal/city pages not in sitemap; no Lighthouse |
| Performance | 55 | Vite build passes; no Lighthouse/Web Vitals measurement |
| Production readiness | 35 | Repository config strong; hosting/DNS/backups/monitoring/credentials external |

**Overall product completion ≈ 64%.** This counts capability, not paperwork: 13 categories still have shallow ERP, several optional features are absent, external infrastructure is not provisioned, and legal/owner approvals are outstanding. **No revenue is guaranteed.**

---

## 4. Decision rationale

- **NO-GO for production:** the mandatory gates all pass locally (tests, Pint, lint, build, audits, caches, migration+seed), but production deployment requires real hosting, DNS/TLS, credentials, backups, monitoring, external security testing, legal review and owner authorization. Those are not present.
- **CONDITIONAL GO for staging/UAT:** no critical local failure remains in the audited areas; remaining gaps are disclosed, scoped and mostly external or owner-dependent.
- Passing tests do not mean every business module is complete.
- No claim of 100% completion is made.
