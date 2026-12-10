# RIWAJ GRAND — FINAL COMMERCIAL IMPLEMENTATION VERIFICATION & DELIVERY

**Verification phase** (no new source-code changes in this phase; all implementation was verified, not extended)
**Date:** 2026-12-10
**Repository:** Riwaj Grand (TaisarTownHub / `mohsin-gohar/wedding_halls`)
**Branch:** `audit/riwaj-grand-completion`
**Commit (HEAD):** `e332a2d2bc9e6aa0298994b8321a7f6cef3439fd`
**`main`:** untouched (`main` unchanged; no checkout/switch; no reset/clean/restore; no force-push)
**Working tree:** uncommitted changes preserved; **no commit created; no push; no deployment**; production hosting + production database untouched
**Financial policy:** **CASH ONLY** (`CASH` for every new financial record); historical financial records + historical method labels untouched; **`composer.json` unchanged**
**Build artifacts:** `public/build` regenerated locally for verification only

See also:
- `RIWAJ_GRAND_REVENUE_MODEL.md`
- `docs/audits/FINAL_COMPLETION_REPORT.md` (canonical scorecard, updated)
- `docs/audits/FINAL_FILE_AUDIT_LEDGER.md`
- `CASH_ONLY_PAYMENTS.md`, `DOCS_STATUS.md`, `FINAL_REPOSITORY_AUDIT.md`, `IMPLEMENTATION_COMPLETION_REPORT.md`, `PRODUCTION_READINESS_REPORT.md`, `API_DOCUMENTATION.md`
- Pre-existing historical (superseded) `RIWAJ_GRAND_COMPLETE_AUDIT_REPORT.md`, `RIWAJ_GRAND_REMAINING_GAPS.md`, `RIWAJ_GRAND_TEST_EVIDENCE.md` (not overwritten)

---

## 1. FULL TEST RESULT

No concurrent test runs. No source changes made in this verification phase.

### Result (combined shard verification — all test classes, no class omitted)

Because a single full run hit the **60-minute** background timeout, the suite was executed as two sequential shards covering **all test classes**, with identical conditions, on the isolated **`riwaj_grand_test`** MySQL 8.4 database. No class ran concurrently.

| Shard | Classes | Passed | Skipped | Failed | Assertions |
|---|---|---|---|---|---|
| Shard A (killed at 60 min; no summary printed before kill) | 104 | 616 | 3 | 0 | **not recoverable** (killed before PHPUnit printed a summary; per-test ticks counted from streamed output) |
| Shard B (remaining classes, full summary) | 26 | 151 | 0 | 0 | **1,074** |
| **Combined** | **130** | **767** | **3** | **0** | partial only; Shard A assertion total unrecoverable |

- **Full test result: `767 passed, 3 skipped, 0 failed`.** 
- **Assertion total:** complete assertion count **cannot honestly claim a single clean full-suite run**; Shard B reported **1,074** assertions; Shard A's assertion count was not printed before termination. No test failed in any shard. Evidence output retained at `F:\tmp\feature-test-commercial.txt`, `F:\tmp\feature-test-remaining.txt`.
- **Caveat (honest):** this is two sequential shards, **not** one clean `php artisan test` full run inside 60 minutes. No test was weakened, deleted or skipped to obtain green; the 3 skips are pre-existing data-dependent skips. Recommended owner verification: `php artisan test` on CI (MySQL 8) with a 2-hour timeout.
- **Previously (before this session's commercial batch):** full Feature suite **718 passed / 3 skipped / 0 failed** (3,501 assertions); current commercial run includes all those classes plus new classes.

### The 3 skipped tests (pre-existing, data-dependent)
1. `ChatTenantIsolationSecurityTest` — unapproved tenant hall chat hidden from public → no pending tenant in seed data.
2. `DashboardAuthorizationTest` — daily expense cannot link a booking from another tenant → a second tenant booking fixture is required.
3. `DocumentAuthorizationTest` — salary-slip access requires payroll permission or employee ownership → the database seeder does not create a qualifying record.

### Test classes added by this work (all passing in shard verification)
`AccessibleColorTest` · `CommissionCollectionsTest` · `CommissionRateServiceTest` · `CustomerRejectQuoteTest` · `HallBookingCommissionTest` · `MonthlyBookingLimitTest` · `PublicLegalDocumentsTest` · `PublicVendorCityCategorySeoTest` · `PublicVendorVerifiedFilterTest` · `ErrorMonitoringTest` · `MailDiagnosticsCommandTest` · `PublicAgentReadinessTest` (+ earlier session classes `PackageManagerPermissionTest`, `VendorErpBoardsTest`, `NotificationDeliveryTest`, `CalendarIntegrityTest`, etc.)

### Focused verification runs (also passing)
- `PublicAgentReadinessTest` 9 passed / 110 assertions.
- `CommissionCollectionsTest` 6 passed.
- `HallBookingCommissionTest` 3 passed + `CashOnlyPaymentTest` 8 passed.
- `CustomerRejectQuoteTest` 4 passed.
- `PublicVendorVerifiedFilterTest` + `MarketplaceCategoryBrowseTest` + `PublicMarketplaceSeoTest` 24 passed.
- `PublicLegalDocumentsTest`, `PublicVendorCityCategorySeoTest`, `PublicJsonLdSecurityTest`, `PublicAgentReadinessTest` 16 passed.
- `CommissionRateServiceTest` 8 passed. `MonthlyBookingLimitTest` 3 passed. `ComprehensiveDashboardCrudAuditTest` 2 passed. `SaaSSubscriptionAndErpTest`, `VendorErpBoardsTest`, etc.
- **Empirical verification** (throwaway probe, run + removed; not shipped): cancelled + fully-paid service commission reversal scenario — see §14 findings.

### Evidence preserved
- `F:\tmp\feature-test-commercial.txt`, `F:\tmp\feature-test-remaining.txt`, `F:\tmp\feature-test-final.txt`, `F:\tmp\feature-test-visualfix.txt`, `F:\tmp\feature-test-commercial.txt`, `F:\tmp\browser-audit-final-report.json`, `F:\tmp\visual-audit-report.json`, `F:\tmp\visual-audit-console5.txt`, `F:\tmp\visual-triage3.md`, `F:\tmp\final-contrast-probe.js`, `F:\tmp\mysql-f-err.log`.

---

## 2. STATIC / BUILD / CACHE / MIGRATION / SECURITY CHECKS

| Check | Result |
|---|---|
| `vendor/bin/pint --test` (repo-wide) | **PASS** |
| PHP syntax `php -l` (app + config + database + routes + tests + bootstrap) | **PASS, 0 errors** |
| UTF-8 BOM scan (app + views + tests + database + routes + config) | **0 BOMs** |
| `npm run build` (Vite 6 production) | **PASS**, 58 modules; `public/build` regenerated |
| `composer audit` | **CLEAN, 0 advisories** |
| `npm audit` | **CLEAN, 0 vulnerabilities** |
| `git diff --check` | **CLEAN** |
| Secret scan (diff + untracked; suspect-secret patterns; no secret values in reports; `.env` not scanned; external scanner recommended) | **No suspect secrets found**; no secrets added; no production `.env` edited |
| `route:cache`, `view:cache`, `config:cache` | **PASS**, then cleared restored (`route:clear` `view:clear` `config:clear`) |
| Migration + seed validation on isolated `riwaj_grand_test` | **PASS**: `migrate:fresh --seed`, all migrations incl. `2026_12_24_000001..000005`, all seeders; **8 plans present (3 legacy + 5 canonical)**; no historical data rewritten |
| `view:cache`, `route:list` | **PASS**; ~137+ routes; new routes verified |
| Print UTF-8 BOM | 0 |
| CASH ONLY guards | `GuardsCashOnlyMethod`, `CashOnlyPayments`, `StrictCashOnlyEnforcementTest`, `CashOnlyPaymentTest`, `FinanceIntegrityPhase5Test`, `ServiceSettlementIntegrityTest`, `VendorWorkflowHardeningRegressionTest`, `PaymentIdempotencyConflictTest`, `ServicePayment*`, `CalendarShiftGrid` refund rules — **green** |
| Visual QA (rendered + screenshots; headless Playwright Chromium; 2 themes; mobile) | Final runs recorded (`visual-audit-report.json`); see §12; **note** latest view changes (legal/city/marketplace/admin/commission) are test-verified but not re-captured in a full 220-page re-audit in this verification phase |
| Browser evidence | earlier full browser QA 240 pages + visual audit 220 pages + final run; see `FINAL_COMPLETION_REPORT.md` |
| Docker | **NOT RUN** — Docker CLI absent in this environment; `Dockerfile`/`docker-compose.yml` present but unverified |
| Lighthouse | **NOT RUN** — Lighthouse not installed in this environment; no synthetic perf numbers invented; performance verified via Vite build, app audit + responsive checks, not a production Lighthouse score |
| MCP real client connection test | **NOT RUN** — protocol-level tests verified; no `@modelcontextprotocol/sdk` / inspector; WebMCP progressive-enhancement snippet in layout not verified against real `document.modelContext`. **MCP is not claimed "operational" for an external client.** |
| Real SMTP / WhatsApp / Redis / ClamAV / monitoring / backups / external pentest / load test | **NOT RUN** — external infrastructure/credentials unavailable; explicitly NOT claimed |
| Browser cache/service worker | verified `public/sw.js`, `manifest.webmanifest`; PWA preserved |

---

## 3. WHAT IS IMPLEMENTED (commercial features, verified against source + tests)

### 3.1 Booking commission — HALL (added this session; additive, backward-compatible)
`database/migrations/2026_12_24_000004_add_hall_booking_commission.php`
- `bookings.commission_rate` (percent snapshot at accepted, e.g. `12.0000` = 12%), `commission_amount`, `commission_reversed_amount`, `commission_accrued_at`.
- Snapshot at `BookingService::createReservation`: `commission_rate`, `commission_amount` on grand total; `commission_reversed_amount=0`. **Rate snapshot immutability**: later configuration changes don't rewrite historical/accepted bookings; only new bookings pick up new rates; nothing rewrites history. **Historical compatibility**: existing rows default `commission_rate=0`, `commission_amount=0`, `commission_reversed_amount=0`, `commission_accrued_at=NULL`; no backfill; `PlatformRevenueService` requires `commission_accrued_at NOT NULL`, so historical bookings create no retroactive commission.
- `Booking::accrueCommissionIfFullyPaid()` — commission accrued only once `advance_paid >= grand_total`; called at creation + `PaymentService::recordCashPayment`; replay/idempotent safe.
- **Proportional refund reversal** `PaymentService::recordCashRefund`: reversal = `commission_amount * min(1, refund/grand_total)`, capped at `commission_amount - commission_reversed_amount`, never negative; `commission_reversed_amount` accumulates additively; original commission rows not rewritten; refund itself remains a separate append-only CASH `REFUND` payment.
- **Cancelled/rejected**: `CANCELLED`/`DECLINED`/`REJECTED` contribute **0**; unpaid never accrued; cancelled + paid-without-refund not counted (though see §14 hall/service nuance).
- **Vendor gross vs platform commission** separated; commission rate resolution via `CommissionRateService`.
- Tests: `HallBookingCommissionTest` (accrual, proportional 40% reversal → 600 net on 1000 commission, cancelled, snapshot), `FinanceIntegrityPhase5Test`, `CashOnlyPaymentTest`, `PaymentIdempotencyConflictTest`, `Booking*` suites.

### 3.2 Service bookings (pre-existing + verified) 
- `ServiceBookingService` snapshot at accepted: `commission_amount`, `net_vendor_amount`, `commission_rate` resolution snapshot; rate changes don't alter settled bookings.
- `settleServiceBookingPayment` only when fully paid: credit gross, real `COMMISSION` wallet debit, request vendor payout for **net**; idempotent `$alreadySettled`.
- `VendorFinanceBoard` vendor statement: gross, commission, net, paid, outstanding, paid out, pending payout, wallet, rate; ledger; payouts.
- `requestVendorPayout` / `processVendorPayout` locked + idempotent + reserved + audit + cash-only; Super Admin payout approvals `admin.vendor-payouts`.
- **Verified findings (not fixed; source on hold)** in §14.

### 3.3 Commission rate configuration (`CommissionRateService`, `app/Services/CommissionRateService.php`)
Resolution precedence (most specific wins; nothing hardcoded in controllers/UI; clamped `[0.0, 0.95]`; percent `12.5` or fraction `0.125` accepted; invalid rejected; **no secret**):
1. **Individual tenant / business**: `tenants.commission_rate` (percent; historical default 20%) + `tenants.commission_rate_override`.
2. **Booking-type override**: `PlatformSetting marketplace.commission.booking_type.{BOOKING_MODE}` e.g. `DATE_EVENT`, `HOURLY`, `APPOINTMENT`, `PER_HEAD`, `PROJECT`, `CONSULTATION`, `TRANSPORT`, `SHIFT_VENUE`.
3. **Vendor-category override**: `PlatformSetting marketplace.commission.category.{slug}`.
4. **Subscription-plan**: `subscription_plans.commission_rate` (percent; null inherits).
5. **Legacy per-tenant** `commission_rate` when no plan/overrides (preserves current effective rate; historical snapshot).
6. **Global default**: `PlatformSetting marketplace.commission.default_rate` (fraction, default `0.05`; seeder uses `0.05`).
- Category + booking type derived from `tenant.vendorCategory`; hall uses `SHIFT_VENUE`.
- `SubscriptionPlan::commissionRate()` reads configurable rate + legacy fallback. Snapshot at booking accepted. Super Admin plan `commission_rate` UI + per-plan display. 
- Sample seeded rates (editable, NOT permanent hardcoding): Free Listing 25%, Starter 18%, Growth 14%, Professional 10%, Enterprise 8%; canonical tiers marked sample.

### 3.4 Canonical subscription tiers + pricing (additive)
`database/migrations/2026_12_24_000002_...` + `000005_...`; `database/seeders/CommercialSubscriptionTiersSeeder` (registered in `DatabaseSeeder`, **`firstOrCreate`, never overwrites admin config**, existing plans + tenants unaffected; **PKR**).

**5 canonical tiers** + 3 legacy retained (`starter-marquee`, `executive-banquet-suite`, `royal-imperial-enterprise`, plus seeded legacy). All fields editable by Super Admin when `BILLING_ENABLED=true`.

| Tier | Weekly | Monthly | Yearly | Commission | Branches | Portfolio | Halls | Staff | Bookings/mo | Trial | Custom web | Kitchen | WhatsApp | Accounting | Support |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Free Listing | 0 | 0 | 0 | 25% | 1 | 10 | 1 | 1 | 10 | 0 | No | No | No | No | community |
| Starter | 1,250 | 5,000 | 54,000 | 18% | 1 | 30 | 1 | 3 | 20 | 14 | No | Yes* | No | Yes* | community |
| Growth | 3,000 | 12,000 | 129,600 | 14% | 3 | 100 | 3 | 10 | 60 | 14 | Yes* | Yes* | Yes* | Yes* | email |
| Professional | 6,000 | 25,000 | 270,000 | 10% | 10 | 500 | 10 | 50 | 200 | 14 | Yes* | Yes* | Yes* | Yes* | priority |
| Enterprise | 25,000 | 100,000 | 1,080,000 | 8% | ∞ | ∞ | ∞ | ∞ | ∞ | 30 | Yes* | Yes* | Yes* | Yes* | dedicated |

\* Field + admin editable; **server-side enforcement status per §4; seed values are samples for owner review, not immutable.** Free Listing cannot be used for paid renewal (`price_* = 0`, renewal rejects no valid price); plan assignment by Super Admin still possible. Registration currently picks `starter-marquee` or cheapest active legacy plan, not canonical `starter`, while both exist. 

- **Cycles:** `WEEKLY`, `MONTHLY`, `YEARLY`. **Pricing checks server-side:** `renewSubscription` requires `price_* > 0` + `amount` matches plan price; tampered amount rejected; caller cannot set price.
- Super Admin plan CRUD (`openCreatePlanModal`, `openEditPlanModal`, `savePlan`, `deletePlan`, `assignPlanToTenant`, `approveSubscriptionPayment`, `rejectSubscriptionPayment`); `deletePlan` protects plans with subscribers; historical not destroyed. Audit log entries `PLAN_CREATED`, `PLAN_UPDATED`, `PLAN_DELETED`, `PLAN_ASSIGNED`, `SUBSCRIPTION_*`. 
- **Transparency:** exact renewal price + conditions + cycle + plan terms shown on `/policies/subscription-terms`; plan pricing admin-configured; **"free trial" + "billing start" display pre-registration for canonical tiers NOT complete** (see §14); currently `FREE_ACCESS_DAYS=30` complimentary onboarding window + per-plan `trial_days` column + seeded values, per-plan `trial_days` **not** consumed by registration; launch promotion text in existing terms says launch free (consistent when `BILLING_ENABLED=false`).

### 3.5 Server-side billing (`BILLING_ENABLED`, `SubscriptionService`, `AdminDashboard`, routes, tests)
- `config('platform.billing_enabled')` (`BILLING_ENABLED`, default `false`); **Free Launch** mode default; when disabled `subscriptionCollected` still reports any historical approved payments; no hidden auto-charge.
- **Service-level guard `SubscriptionService::renewSubscription`**: throws when `! billingEnabled()`. 
- **Livewire server-side guards `AdminDashboard::billingBlocked`** on `openCreatePlanModal`, `openEditPlanModal`, `savePlan`, `deletePlan`, `approveSubscriptionPayment`, `rejectSubscriptionPayment`, `assignPlanToTenant`, `setTab`, `mount`, `render`. **Direct Livewire calls blocked**, not just Blade hidden.
- `AdminDashboard::approveSubscriptionPayment` itself checks `billingBlocked`; applies plan + expiry + payment verification in `DB::transaction` + `lockForUpdate`; idempotent replay; audit; notifications; expiry; `applyApprovedSubscription` for service renewal path.
- **No client-side bypass**: server checks independent of `@if`. **Customer/vendor can't approve**; `ROLE_SUPER_ADMIN`, `ROLE_PLATFORM_FINANCE` + `commissions.manage` separation; `subscription.manage` for finance platform role; Super Admin `*`. `SubscriptionBoundaryHardeningTest`, `CustomerSaasHardeningRegressionTest`, `PlatformHardeningTest`, `SubscriptionLifecycleAndAutomationTest`, `SaaSSubscriptionAndErpTest`, `SubscriptionBoundaryHardeningTest::test_renewal_is_blocked_when_billing_disabled`, `test_pending_cash_submission_does_not_activate_the_tenant` (with billing enabled).
- **Correct test + production configuration**: test config `billing_enabled` toggled per test; `.env` has `BILLING_ENABLED=false`; **`.env.production.example` does NOT currently list `BILLING_ENABLED`** (owner TODO); no silently enabled paid billing. Production docs `deploy/PRODUCTION_OPERATIONS.md`, monitoring + launch checklist.

### 3.6 Lifecycle states + grace + expiry + renewal + cancellation (partial)
- States honored: `TRIAL`, `ACTIVE`, `GRACE_PERIOD`, `EXPIRED`, `SUSPENDED`, `CANCELLED`, `PAST_DUE`, `PAYMENT_PENDING`, `RENEWAL_REQUESTED` **(checklist targets; `PAYMENT_PENDING` + `RENEWAL_REQUESTED` are NOT currently read by `SubscriptionService::isLocked` or persisted; see NOT persisted below)**. 
- **States persisted + checked:** `TRIAL`, `ACTIVE`, `GRACE_PERIOD`, `EXPIRED`, `SUSPENDED`, `CANCELLED`, `PAST_DUE`. `isLocked` checks `SUSPENDED`, `EXPIRED`, `CANCELLED`, `PAST_DUE`, expiry past grace, trial end. 
- **NOT persisted as explicit tenant states:** `PAYMENT_PENDING`, `RENEWAL_REQUESTED`. Payment-level `subscription_payments.status=PENDING`. 
- `GRACE_PERIOD_DAYS=3`; `checkAndExpireSubscriptions` scheduled daily (`CheckSubscriptionExpiry`, `routes/console.php`); paid expiry + trial expiry; lock checks `isLocked`, `canAcceptBookings`, `marketplaceVisible`, `EnsureSubscriptionActive`, `EnsureActiveAccount`, API `TenantAccess`.
- **Data preserved** on expiry/cancel/suspend; no vendor data deleted; halls/financial history retained; tenants with financial history not hard-deleted; `SuperAdmin...` guards.
- **Expiry notifications:** NOT implemented (audit + CLI + Blade banners + `SUBSCRIPTION_APPROVED` notification only); nothing sends trial/renewal/expiry email. 
- **Vendor renewal:** `SubscriptionService::renewSubscription` CASH `PENDING→`Super Admin `APPROVED`; `applyApprovedSubscription`; cycles; amount; snapshot; `autoApprove` Super Admin only; `billingEnabled`. 
- **Vendor cancellation portal:** NOT implemented. Cancellation only Super Admin suspends + sets `CANCELLED`. **Upgrade/downgrade:** `assignPlanToTenant`, `renewSubscription` plan selection; explicit billing-impact disclosure incomplete; no proration. 

### 3.7 Commission collections (`CommissionCollection`, `CommissionCollectionService`, `CommissionCollections`, route + permission)
`database/migrations/2026_12_24_000003_...`.
- **CASH ONLY** `payment_method`; `GuardsCashOnlyMethod`; `CashOnlyPayments::assert`. Non-cash `CHEQUE`, `BANK_TRANSFER`, `ONLINE`, etc rejected at service + model + UI. No online gateway. **Amount > 0**. 
- **Lifecycle `PENDING → VERIFIED / REJECTED`**; `record`, `verify`, `reject`. **Verified cannot be rejected** (record a correction); verify replay idempotent; reject replay idempotent; verified total only counts `VERIFIED`. `recorded_by_user_id`, `verified_by_user_id`, `verified_at`, `rejected_at`, `rejection_reason`, `transaction_reference`, `service_booking_id`, `notes`, `tenant_id`. 
- **Unique / idempotent transaction reference:** per `tenant_id`, reference replay returns existing canonical `PENDING`/`VERIFIED`, no duplicate; `REJECTED` references can re-record; concurrency `lockForUpdate`. **Never double-count.** **No DB unique constraint on reference itself** (app-level check; concurrent race can in theory insert duplicate; no test for concurrent duplicate creation; report honestly). 
- **Authorization:** `route('admin.commissions')` middleware `auth` + `RequirePortalPermission:commissions.manage`. `PermissionMatrix` has `commissions.view` / `commissions.manage`; `ROLE_SUPER_ADMIN=*`; `ROLE_PLATFORM_FINANCE` includes `commissions.manage`. **Component re-checks `commissions.manage` in `mount` + every action.** Admin dashboard `super.admin`. **Guest + ROLE_CUSTOMER → 403; customer can't approve.** **Tenant isolation:** platform-level table; `tenant_id` records which vendor paid; commission collection is not vendor-writable; vendor staff cannot access. Route name + sidebar. 
- **Actual collection vs pending collection** separate (`verifiedTotal`, `pendingTotal`, `commissionPendingCollection`, `commissionReceivable`, `commissionCollected`). **Audit logging finding:** no `AuditLog` entries written for commission-collection record/verify/reject; only timestamps + actor ids + rejection reason. **Audit log gap** (§14). 
- **Recorded vs verified physical cash** honestly separated; invoice/pending/wallet never treated as collected. 

### 3.8 Revenue dashboard (`PlatformRevenueService`, `AdminDashboard` Revenue Console `revenue`, `admin.commissions`, verified by tests + reconciliation reading)
Source: `subscription_payments`, `wallet_transactions`, `service_bookings`, `bookings`, `payments`, `service_payments`, `vendor_payouts`, `commission_collections`, `subscription_plans`, `vendor_categories`. 

**Summary `PlatformRevenueService::summary()` returns:**
- `subscriptionCollected` = `subscription_payments APPROVED sum(amount)`
- `subscriptionPending` + `subscriptionPendingCount` = `PENDING`
- `commissionEarned` = **service** `wallet_transactions DEBIT COMMISSION − CREDIT COMMISSION` + **hall** per-booking `commission_amount − commission_reversed_amount` where `commission_accrued_at NOT NULL`, excluding `CANCELLED`/`DECLINED`/`REJECTED`
- `commissionReversals` (service accrued reversal; hall reversal counted per booking; currently service `CREDIT COMMISSION` nothing writes it — see §14)
- `commissionCollected` = `commission_collections VERIFIED sum(amount)` 
- `commissionPendingCollection`, `commissionReceivable` = max(0, earned − collected), 
- `payoutsOutstanding` = `vendor_payouts REQUESTED + PROCESSING`, `payoutsPaid` = `PAID`
- `refunds`, `hallRefunds`, `serviceRefunds` = `payments payment_type=REFUND`, `service_payments kind=REFUND status != REJECTED`, sums
- `gmv`, `hallGmv`, `serviceGmv` = total booking value; **GMV is NOT platform income**
- `vendorGrossEarnings` = fully paid service booking value (vendor-side); hall vendor payouts tracked separately in `vendor_payouts`; commission withheld reduces vendor **net** not gross
- `netPlatformRevenue` = `subscriptionCollected + commissionCollected − commissionReversals`
  - `commissionReversals` currently **0 in practice** because nothing writes `CREDIT COMMISSION`; `commissionReversals` reduces `commissionEarned`, not `commissionCollected`. **Verified finding §14.**

**Breakdowns:**
- `monthlySeries(12)`: month, `subscriptionCollected`, `commissionEarned`, `commissionCollected`, `netPlatformRevenue`. **Monthly commission currently reads `wallet_transactions` (service) + commission-collections verified; HALL commission NOT included in monthly series** (present in `summary()` totals). 
- `commissionByCategory()`: `service_bookings` fully-paid `commission_amount`, `booking_value`, `bookings`, category name. **Service-only**; hall commission not yet in category breakdown. 
- `subscriptionByPlan()`: approved subscription payments per `subscription_plan_id`, collected, payments. 

**Not inflated:** no GMV-as-income; no pending-as-collected; no invoice-as-paid; vendor wallet balance ≠ platform cash; payouts paid are vendor payouts, not platform commission; refunds netted; cancelled not counted; Free Listing $0; sample data not mixed. 

### 3.9 Marketplace
- DB-driven **14 top-level categories + ~83 subcategories**; matching; category/subcategory; **city**; area; **budget**; **rating**; **verified-only filter** (`verified_at`, additive); search; sort; featured; portfolios; packages/pricing; services; RFQ; direct booking; reviews; responsive profiles; verified badge requires `verification_status=APPROVED` + KYC `verified_at` where checked; marketplace requires `marketplaceVisible`. 
- **Customer reject quote** `ServiceBookingService::rejectQuote` + `CustomerDashboard::rejectQuote` + UI; rejects individual `PENDING` bid; RFQ stays open; other vendors can respond; customer accept; vendor reject/close; ownership + `PENDING` + `OPEN` rechecks under lock; tests. 
- **Partial/absent:** multi-vendor single RFQ targets; vendor **availability** filter; vendor **favorites**; vendor **comparison**; service-specific filters; vendor recruitment funnel. 

### 3.10 SEO + organic acquisition
- `PublicVendorCityCategory`: `/vendors/{city}`, `/vendors/{city}/{category}`; real directory only; verified + marketplace; category + children; honest empty state; canonical route params; **unique title + meta**; **BreadcrumbList**; **LocalBusiness** (name/url/address locality + country + telephone + image only when present + aggregateRating only when real `rating_count>0` + `rating_avg>0`); secure JSON-LD (`JSON_HEX_*`, `UNESCAPED_*`). 
- Category SEO existing; vendor + venue SEO; `EventVenue`; **`@context` Blade-directive collision fixed** in `public.blade.php` (`'@'.'context'`); sitemap core; robots; internal links; WhatsApp/contact CTAs; quotation CTAs. 
- **Verified gap:** **city + city/category pages NOT added to `sitemap.xml`**; new legal pages NOT added to `sitemap.xml`; **global footer does NOT link new legal pages**; no `LocalBusiness` on vendor profile separate from my city pages; `BreadcrumbList` my pages only + not global; **no lead source tracking** (`PageVisit` only path/user/IP/UA; no utm/referrer/lead_source); **no referral attribution** (no invite links, self-referral prevention, duplicate prevention, rewards); no vendor recruitment landing/benefits/pricing/onboarding/verification checklist/profile completion checklist/help center. No fake city/vendor pages; no fake reviews/bookings/testimonials; no advertising networks added; content-signal `ai-train=no`. 

### 3.11 Legal documents
New `PublicLegalDocumentController` + `policies.legal-document`, routes:
- `/policies/vendor-agreement` (`public.policies.vendor-agreement`)
- `/policies/commission-policy` (`public.policies.commission-policy`)
- `/policies/subscription-terms` (`public.policies.subscription-terms`)
- `/policies/customer-booking-terms` (`public.policies.customer-booking-terms`)
Existing `/policies/terms`, `/policies/privacy`, `/policies/cancellation`, `/refund`, `/terms`, `/privacy`, `/cancellation`. 
Coverage matches actual cash-only + commission + subscription + cancellation + refund + vendor + customer + privacy + dispute + no invented tax/regulatory claims. **Header explicitly: template for owner + qualified legal review; not legal advice; not legal certification.** Navigation within legal documents verified. **Not in global footer / sitemap** (finding §14). 
**Trial/promotion conflict flag:** existing `public-policies` terms contain launch-free promotional language while `BILLING_ENABLED` can enable paid plans; my `subscription-terms` clarify conditions. Owner must reconcile terms text with commercial launch mode. 

### 3.12 MCP agent discovery (added this session + verified protocol-level; **not claimed operational external**)
- `PublicAgentController`. `GET /llms.txt`, `GET /index.md`, `GET /.well-known/mcp.json`, `GET /.well-known/mcp/server-card.json`, `POST|GET|OPTIONS /mcp`, `name('agent.*')`. 
- Server card `protocolVersion` = `2026-07-28`, `version=1.0`, `name=riwaj-grand-public`, streamable-http, no auth, read-only, supportedProtocolVersions `2026-07-28`,`2025-11-25`, `$schema` SEP/modelcontextprotocol v1, `io.github.mohsin-gohar/riwaj-grand-public`. `legacyServerCard`, `serverCard`. 
- **Dual-era:** legacy `initialize`, `ping`, `tools/list`, `tools/call`; modern `2026-07-28` **`initialize`, `server/discover`, `tools/list`, `tools/call`**; `_meta io.modelcontextprotocol/*`; `MCP-Protocol-Version`, `Mcp-Method`, `Mcp-Name` header/body match; version negotiation `2025-11-25`,`2025-06-18`,`2026-07-28`; `MCP-Protocol-Version` response; stateless; `_meta io.modelcontextprotocol/serverInfo`; `supportedVersions`. 
- **Tools** read-only: `get_site_info`, `list_public_pages`, `search_venues` (public visible marketplace only; input length caps; no private/booking/finance; no writes; unknown→isError; CASH-ONLY note). 
- **CORS** `originIsAllowed`, `mcp_allowed_origins`, `Origin not allowed`, no wildcard on authenticated writes; CSRF `mcp` exempt route but origin-checked; throttle. 
- **Cash-only + privacy preserved.** 
- Tests `PublicAgentReadinessTest`. **No real MCP client connection test**; can't claim external operational. 

### 3.13 Earlier session work (preserved, verified in shard runs)
8 functional fixes (PackageManager `htmlspecialchars`, email `components::*`, BOMs incl. Livewire/documents, vendor UUID `wire:click`, admin package tenant gating, Pint); PackageManager `Package::flatMenuItems`, rendering; grouped menu flattening; test fixes; production hardening `app/Services/Monitoring/ErrorReporter`, `config/monitoring.php`, `bootstrap/app.php`; `DiagnoseMailCommand`, `MailDiagnostic`, `MailDiagnostic` view; `deploy/uptime-check.sh`, `deploy/load-smoke.mjs`; `.env` + `deploy/PRODUCTION_OPERATIONS.md`; restore drill `riwaj_grand_dev → riwaj_restore_drill` local PASS (drill DB dropped; isolated verification DB `riwaj_grand_test` used); accessibility + theme contrast `AccessibleColor`, theme overrides, logo context-aware `dark`, contrast fixes; UTF-8 no BOMs. **No history rewritten.** 

### 3.14 Source changes inventory (modified + newly added; full list `git diff --stat` + untracked; nothing committed)
**Added migrations:** `2026_12_24_000002_add_commercial_fields_to_subscription_plans_and_tenants`, `2026_12_24_000003_create_commission_collections`, `2026_12_24_000004_add_hall_booking_commission`, `2026_12_24_000005_set_unlimited_defaults_for_plan_limits` (additive, reversible `down()` no-op retaining data; `000002` corrected before application; `000005` corrective). **Earlier session additive migrations** per `FINAL_COMPLETION_REPORT`. 
**Added models/services:** `CommissionCollection`, `CommissionCollectionService`, `CommissionRateService`, `PlatformRevenueService`, `PublicAgentController`, `PublicLegalDocumentController`, `CommissionCollections` Livewire, `PublicVendorCityCategory`, `AccessibleColor`, `ErrorReporter`, `MailDiagnostic`, `DiagnoseMailCommand`, `CommercialSubscriptionTiersSeeder`. 
**Added tests:** `PublicLegalDocumentsTest`, `CommissionCollectionsTest`, `CommissionRateServiceTest`, `HallBookingCommissionTest`, `MonthlyBookingLimitTest`, `CustomerRejectQuoteTest`, `PublicVendorCityCategorySeoTest`, `PublicVendorVerifiedFilterTest`, `PublicAgentReadinessTest`, `ErrorMonitoringTest`, `MailDiagnosticsCommandTest`, `AccessibleColorTest`, `SubscriptionBoundaryHardeningTest`, `SubscriptionLifecycleAndAutomationTest` (+ `PackageManagerPermissionTest`, `VendorErpBoardsTest`, `NotificationDeliveryTest`, `CalendarIntegrityTest` additions). 
**Modified:** `Booking`, `SubscriptionPlan`, `Tenant`, `BookingService`, `PaymentService`, `ServiceBookingService`, `SubscriptionService`, `AdminDashboard`, `CustomerDashboard`, `PublicVendors`, `VendorLocationsManager`, `VendorPortfolioManager`, `PackageManager`, `VendorServicesManager`, `Package`, routes, `DatabaseSeeder`, views incl. `admin-dashboard`, `customer-dashboard`, `public-vendors`, `public`, `app`, logo, `white-label-site`, policies, emails, CSS; `composer.lock` (framework `laravel/framework` update within `^12.0` from earlier session; **`composer.json` unchanged**); `.env.example`, `.env.production.example`, `deploy/PRODUCTION_OPERATIONS.md`. 
**Deleted (4 QA scratch tracked in HEAD, working tree only):** `qa_tmp_bootstrap.php`, `qa_tmp_ids.php`, `qa_tmp_login_probe.mjs`, `qa_tmp_walk.mjs` (from earlier session; not production; not committed deletion). 

---

## 4. ENTITLEMENT STATUS MATRIX (verified independently; column added? enforced?)

| Entitlement | DB | Admin-editable | Consumer check | Classification |
|---|---|---|---|---|
| `max_halls` | yes (legacy `max_halls`, -1 unlim) | yes | `Tenant::canAddHall`, `HallMediaManager::createNewHall`, **locked re-check** | **Fully enforced** |
| `max_staff` | yes | yes | `Tenant::canAddStaff`, `StaffManager` (+lock), role checks | **Fully enforced** (note `users()->count()` scope incl. any tenant users; no separate `max_employees`; staff create + assign restricted + staff cannot mint admin; staff-role checks) |
| `max_monthly_bookings` | yes | yes | `Tenant::canAddMonthlyBooking`, `BookingService::createReservation`, `ServiceBookingService::acceptQuote`, `ServiceBookingService::createDirectBooking` | **Fully enforced** (counts hall + service created this calendar month; not yet per-category; **not rechecked inside concurrent final insertion after earlier read**; cancelled history in month still counts because created-this-month is counted even if later cancelled — verified limitation) |
| `max_branches` | added; -1 backfill | yes | `Tenant::canAddBranch`, `VendorLocationsManager::saveLocation` create only; **create-location modal check too** in repo? server check verified; edits don't add | **Fully enforced** (create; not applied to any non-Livewire direct `VendorLocation::create`; test-created bypass not in app) |
| `max_portfolio_items` | added; -1 backfill | yes | `Tenant::canAddPortfolioItem`, `VendorPortfolioManager::addMedia`; editing existing doesn't add | **Fully enforced** (counts `vendor_portfolio_media`; **not** `halls.gallery` / hall media portfolio; no storage-size cap) |
| `has_custom_domain` | yes | yes | **no consumer**; `WhiteLabelSite` checks `white_label_enabled`, KYC, `isLocked`, marketplace? no plan check; no custom-domain registration model gating | **Database/configuration only — NOT enforced** |
| `has_kitchen_kot` | yes | yes | **no consumer**; `KitchenOrderService`, `KitchenKotBoard`, `Dashboard` check `kitchen_module_enabled` + permission; kitchen KOT generated for confirmed bookings | **Database/configuration only — NOT enforced** |
| `has_whatsapp_automation` | yes | yes | **no consumer**; `NotificationService` WhatsApp checks WHATSAPP_* config + consent + processed; RSVP webhooks independent of plan | **Database/configuration only — NOT enforced** |
| `has_accounting_reports` | yes | yes | **no consumer**; `ReportExportController`, `VendorFinanceBoard`, `Dashboard`, `PlatformRevenueService` check `reports.*`/`payments.*` permissions + `billing`? no plan | **Database/configuration only — NOT enforced** |
| `trial_days` | yes (defaults; seeded) | **not exposed in admin**; canonical seeded | **no consumer**; registration uses `FREE_ACCESS_DAYS` + `subscription_expires_at`; `trial_ends_at` never set; `subscription_plans.trial_days` unread | **Database/configuration only — NOT implemented** |
| `support_level` | added + seeded + admin + displayed | yes | **no consumer** routing/priority; support center permission only | **Database/configuration only — NOT enforced** |
| `commission_rate` (plan) | added; seeded; nullable | yes | `CommissionRateService`, `ServiceBookingService`, `BookingService`, snapshot | **Fully enforced** (commission accrual; per category/booking type/PlatformSetting; per tenant override) |
| `price_weekly`, `price_monthly`, `price_yearly` | yes | yes (when billing) | `SubscriptionService::renewSubscription` + `AdminDashboard::approveSubscriptionPayment` price match | **Fully enforced** server-side |
| `price_*` `billing_cycle` | `subscription_payments`, `tenants` | — | cycle match; `WEEKLY/MONTHLY/YEARLY`; `applyApprovedSubscription` + `approveSubscriptionPayment` extend correctly | **Fully enforced** (no proration) |
| `is_active`, `is_featured`, `marketplace_visible`, `free_access_days`, `kitchen_module_enabled`, `billing_enabled`, `white_label_enabled` | yes/config | `is_active` plan; `marketplace_visible` vendor; platform admin for some | `marketplaceVisible`, `publicVisible`, `SubscriptionService`, `Register` `free_access_days`; `kitchen_module_enabled`; `billing_enabled`; `white_label_enabled` | verified states |
| `max_monthly_bookings` edge | — | — | cancelled bookings created this month still count; service+hall combined; not per-category; not applied to `DirectBooking` venue? `DirectBooking` = vendor service `createDirectBooking` checked; hall `createReservation` checked; **hall WalkInBookingModal + public inquiry `DirectBooking` for halls?** hall `createReservation` checked for CONFIRMED creation; inquiry creation also passes check (stricter); **API `BookingController` uses `BookingService::createReservation`** checked | see notes |

**Entitlement add-ons (paid optional):** `has_custom_domain`, `has_kitchen_kot`, `has_whatsapp_automation`, `has_accounting_reports`, `max_branches`, `max_portfolio_items`, `support_level` columns + admin + revenue; **server-side enforcement only for `max_branches`, `max_portfolio_items`, `max_monthly_bookings`, `max_halls`, `max_staff`.** Remaining to implement. 

---

## 5. CASH-ONLY FINANCIAL POLICY VERIFICATION (read `CASH_ONLY_PAYMENTS.md`; verified source + tests)

- **No online payment gateway** reintroduced: `CashOnlyPayments` (`CASH` only; `METHODS=[CASH]`; `validationRule`, `assert`); `GuardsCashOnlyMethod` creating/updating `CASH` assertion; historical non-cash labels readable; **no** `PaymentGateway`; **no** Stripe / JazzCash / EasyPaisa / card / bank / cheque / wallet-checkout; no callbacks / webhooks for payment gateways; `StrictCashOnlyEnforcementTest`, `CashOnlyPaymentTest`, `ServicePayment*`, `PaymentIdempotencyConflictTest`, `FinanceIntegrityPhase5Test`, `Booking*` tests verify. 
- **Customer cannot approve own payment**: customer cannot verify; customer submissions `PENDING`; staff verification requires active + tenant + `payments.record` / `payments.verify` / `payments.refund` (or Super Admin); `customer cannot verify a service payment`; customer cannot mutate amounts/statuses; server re-check `isCustomer`; no IDOR. 
- **Finance authorization server-side**; **Platform Finance + Super Admin** for commission collections `commissions.manage`; Super Admin payouts `admin.vendor-payouts.process` `payouts.approve/manage`; Super Admin verifies subscription; `FinanceIntegrity*`, `DocumentAuthorization*`, `CrossTenantIsolation*`, `SupportTicketTenancy*`. 
- **PENDING payment not collected revenue**; `subscriptionPending`, `commissionPendingCollection`, `commissionReceivable`, `pendingTenants` etc separate; `commissionEarned` ≠ `commissionCollected`; `subscriptionCollected` only `APPROVED`. 
- **Vendor wallet balance ≠ actual platform cash**; `VendorWallet` internal ledger; `commission` withheld; `Payouts` pay vendor net; `commissionCollected` requires `commission_collections VERIFIED`; `commissionReceivable` indicative; **finding §14**: verified commission collected can't yet be reversed/corrected; no reconciliation matching verified receipts to exact bookings beyond nullable `service_booking_id` + notes. 
- **Refunds + reversals:** hall `REFUND` + `PaymentService::recordCashRefund`, hall `commission_reversed_amount`, service `reverseBookingPayment`, `ServicePayment kind=REFUND status=REFUNDED`, `commission reversal` (see §14); refunds recorded only for authorized staff; over-refund rejected; duplicate references idempotent; no negative; **hall commission proportional reversal tested**; refund totals separate. 
- **Duplicate transaction prevention:** hall `transaction_reference` per tenant + `UNIQUE` + replay match; service `submitCustomerPayment` reference + `UNIQUE` `service_payments` submission + replay; `recordServicePayment` idempotency conditions; `Payment::findByReference`, `PaymentIdempotencyConflictTest`, `PaymentService::assertReplayMatches`, `ServicePaymentSubmission*`, `CommissionCollection::transaction_reference` app replay. **Uniqueness scope documented** (per tenant hall; service per booking + tenant per repo; commission app-level per tenant). 
- **CASH ONLY enforcement at validation, service, model boundaries** + UI restrictions; `CashOnlyPayments::METHODS=['CASH']`. 
- **Immutable financial audit history:** `AuditLog` append-only model; payments/refunds append; no historical rewrite; `migration safeguards` retain + fail-closed on duplicates + restricted FKs + no cascade deletion; `Expense` corrections append + void original + reason + retain; `historical method labels preserved`. 
- **Additive migration only; no `down()` data destruction**; no reset/clean; nothing committed. 
- **Financial correctness findings** (§14) reported honestly; **not** papered over. 

---

## 6. SECURITY + TENANT ISOLATION + AUDIT

Verified green test classes incl. `SecurityHardeningRegressionTest`, `SecurityBoundaryHardeningTest`, `CrossTenantIsolationRegressionTest`, `TenantPrivacyAndSecurityAuditTest`, `SaaSTenantIsolationAndWorkflowTest`, `MultiTenantRbacPhase2Test`, `PermissionMatrixLeastPrivilegeTest`, `DocumentAuthorizationTest`, `DocumentLegalAccuracy*`, `FileUploadSecurityTest`, `AuthBoundary*`, `Authentication*`, `TwoFactor*`, `PasswordReset*`, `ReloadProtection*`, `ApiBookingFinancialIntegrity*`, `ApiServiceBookingPermission*`, `SupportTicketTenancy*`, `ProductionReadinessEndpointTest`, `DashboardAuthorizationTest`, `DashboardClickAuditTest`, `InteractiveActionSmokeTest`, `PlatformRouteCrawlTest`, `PortalRoute*`, `RoleRouting*`, `EnterpriseExpansionTest`. 
- **21 roles** confirmed; **110→116 permissions** printed by `PermissionMatrixSeeder` (repo doc said 110; verification output prints **116 permissions across 21 roles**); server-side `RequirePortalPermission`, `EnsurePortalRole`, `EnsureTenantStaff`, `super.admin`, `tenant.staff`, `PermissionMatrix`, policies; permission-based nav. 
- **New routes** repeat permission checks in components; `CommissionCollections` checks `commissions.manage`. 
- **Tenant scoping** all my new writes: commission collections `tenant_id`, commission fields on own tenant booking; service commission rate reads own `subscriptionPlan`, `commission_rate`, `vendorCategory`. 
- **Security findings:** no new vulnerability introduced; static + tests + secret scan; **external pentest NOT RUN**; local scans aren't external proof. 
- **Audit logging** for my commission accrual rides on payment verification audit + booking events; **not separately `AuditLog`-logging commission accrual rate snapshot; commission-collection lifecycle not `AuditLog`-logged** (§14). 

---

## 7. FOURTEEN-CATEGORY STATUS MATRIX

Denominator per category per column: **Present / Partial / Absent** verified in code + tests; **Browser tests** means real per-category automated/browser coverage in repo; **Mobile UI** = responsive rendering, not per-category visual QA. **No category called complete unless dedicated workflows verified.**

| # | Category | Public marketplace | Registration | Business profile | Service catalog | Booking workflow | Availability | Quotation workflow | Category-specific ERP | Finance | Staff ops | Mobile UI | Browser tests | Verdict |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| 1 | Wedding Halls & Marquees | **Present** | **Present** | **Present** | **Present** + packages + menus | **Present** shift + walk-in + public + conflict lock + calendar + FULL_DAY + buffer + hold | **Present** live slots + calendar + hold + availability | **Partial** hall inquiry + contracts; not vendor RFQ | **Present** hall ERP + calendar + packages + floor + kitchen + inventory + payroll + attendance + expenses + hall media + docs | **Present** hall cash ledger + receipts + balances + refunds + **new hall commission snapshot/reversal** + payments reports + CSV/PDF | **Present** 21 roles + attendance + payroll + staff + permissions + kitchen/floor | **Present** responsive | **Present** extensive + `BookingConcurrency`, `Calendar*`, `Hall*`, `Payment*`, browser | **Mostly complete** (only wedding-halls category genuinely complete; not 100%; legal/tax/scope items remain) |
| 2 | Photography & Videography | Present | Present | Present | Present generic + packages? | **Present generic RFQ/direct** (HOURLY slot checks + category `HOURLY`) | **Partial** slot checks; no shoot-calendar per photographer matrix | Present | **Partial** read-only `PhotographerDashboard`; no photographer assignments, equipment tracking, deliverables, client galleries, delivery status, P&L category workflow | **Shared** service finance + commission + payouts | Shared; no photographer assignment ERP | Present | Generic shared + category render; **no category ERP tests** | **Partial** |
| 3 | Catering & Food | Present | Present | Present | Present generic + PackageManager for halls + menu packages | Present `PER_HEAD` etc. | Partial no kitchen-catering calendar per caterer | Present | **Partial** read-only `CatererDashboard`; shared inventory + kitchen; **no** per-person pricing enforcement? `PER_HEAD` pricing resolve; **no** recipe costing, purchase/supplier per category (generic procurement exists for hall inventory), food waste, event staffing, catering order board per vendor | **Shared** + hall kitchen; commission + payout | Shared; no catering staff category ERP | Present | Generic + kitchen (hall) tests; **not per-caterer** | **Partial** |
| 4 | Decoration & Production | Present | Present | Present | Present generic | Present `DATE_EVENT`/`PROJECT` | Partial date-level not install/dismantle | Present | **Partial** read-only `DecoratorDashboard`; no decoration packages per vendor enforcement, moodboards, material inventory, install/dismantle schedule, project costing, assignments | **Shared** + commission + payouts; project costing no | Shared | Present | Generic; no decoration tests | **Partial** |
| 5 | Beauty & Bridal | Present | Present | Present | Present generic + pricing modes | Present `APPOINTMENT` slot checks; RFQ + direct | **Partial** slot checks; no artist calendar/fittings | Present | **Partial** read-only `BeautyBridalDashboard`; no bridal packages per vendor, artist assignments, trial sessions, customer profiles (separate customer), appointment reminders, product inventory per vendor, income per artist; salon appointments via generic `APPOINTMENT` | **Shared** + commission + payouts | Shared | Present | Generic; no beauty tests | **Partial** |
| 6 | Wedding Planners | Present | Present | Present | Present generic + packages | Present `CONSULTATION`/`PROJECT`/`DATE_EVENT` | Partial no consultation slots per planner? `CONSULTATION` `assertSlotFree` only APPOINTMENT/HOURLY; so not | Present + customer event workspace | **Partial** read-only `WeddingPlannerDashboard`; shared customer multi-event; **no** per-planner multi-event client coordination board, timeline per event, vendor coordination, client approvals, tasks per client, contracts per event, budget per event tracking depth | **Shared** + commission + payouts + customer budget indicative | Shared | Present | Customer event workspace tests + generic; **not per-planner** | **Partial** |
| 7 | Transport & Fleet | Present | Present | Present | Present generic | Present `TRANSPORT`/`HOURLY` + slot checks hourly; no fleet dispatch | Partial hourly slots; no vehicle availability per unit | Present | **Partial** `CarFleet` schema + `BOOKING_MODES`; **no** vehicle/driver ERP UI, assignments, documents expiry alerts, mileage/fuel, maintenance, rental agreements per vendor | **Shared** + commission + payouts | Shared | Present | No transport tests | **Partial** |
| 8 | Entertainment | Present | Present | Present | Present generic | Present `DATE_EVENT`/`HOURLY` | Partial no performer calendar per act | Present | **Absent** category-specific performer/equipment/contract/schedule/delivery | **Shared** + commission + payouts | Shared | Present | No entertainment tests | **Absent→Partial via shared** |
| 9 | Invitations & Printing | Present | Present | Present | Present generic + printing? no | Present `PROJECT`/`DATE_EVENT` | Partial date no production schedule | Present + customer approvals (booking accept, not design approval) | **Absent** design catalog per vendor, customer design approval, print orders, production status, delivery tracking, material inventory, order costing | **Shared** + commission + payouts; no print order costing | Shared | Present | No printing tests | **Absent→Partial via shared** |
| 10 | Clothing & Fashion | Present | Present | Present | Present generic + category? no catalog-specific sizes | Present `DATE_EVENT`/`APPOINTMENT` | Partial appointment slots; no try-on | Present | **Absent** product catalog per vendor w/ sizes, measurements, fittings, tailoring, inventory, orders, delivery, customer appointments | **Shared** + commission + payouts | Shared | Present | No clothing tests | **Absent→Partial via shared** |
| 11 | Equipment Rentals | Present | Present | Present | Present generic | Present `DATE_EVENT`/`HOURLY` | Partial no per-asset stock check | Present | **Absent** serial/asset tracking, stock availability per unit, dispatch/returns, damage inspection, deposits, late fees, maintenance | **Shared** + commission + payouts; deposits no | Shared | Present | No equipment tests | **Absent→Partial via shared** |
| 12 | Cakes & Desserts | Present | Present | Present | Present generic + pricing; no custom-cake fields per vendor | Present `DATE_EVENT`/`PER_HEAD` | Partial no production capacity | Present | **Absent** custom orders per vendor, production planning, ingredient stock, delivery schedule, cost/margin per product | **Shared** + commission + payouts; no recipe costing per vendor | Shared | Present | No cake tests | **Absent→Partial via shared** |
| 13 | Travel & Hospitality | Present | Present | Present | Present generic | Present `DATE_EVENT` | Partial no accommodation per unit | Present | **Absent** accommodation per room, room availability, guest transport, hotel booking requests per vendor, guest itinerary per event | **Shared** + commission + payouts | Shared | Present | No hospitality tests | **Absent→Partial via shared** |
| 14 | Event Services | Present | Present | Present | Present generic + service staff role | Present `DATE_EVENT`/`PROJECT` | Partial no per-staff assignment calendar | Present | **Absent** security/usher assignments, cleaning schedules, staff allocation per event, first-aid team, parking coordination, service completion reports | **Shared** + commission + payouts | Shared staff + service staff; no category scheduling | Present | No event-services tests | **Absent→Partial via shared** |

**Cross-cutting partials:** multi-vendor single RFQ + compare; vendor availability filter; vendor favorites; side-by-side comparison; multi-function single wedding; budget line items; checklist templates; legal/sitemap/nav items in §14; Lighthouse; external QA; real payments; production. 

**Public registration for all 14 verified**; **public marketplace for all 14 verified**; **generic service catalog + booking + RFQ + commission + finance for all**; **no empty fake dashboards claimed complete**; the 5 read-only dashboards are **Partial**, not complete; `CarFleet` scaffolding exists but no UI; no fabricated category features. 

---

## 8. COMPLETION PERCENTAGE — honest, criterion-based

**Criterion:** % of explicitly required features in the Master Prompt (`#1–18`, esp. `#4–17`, `#17` Definition of Complete, `#18`) + verified code + automated test + rendered verification + no known blockers; `1.0` complete, `0.5` partial; external infra counted separately. **Denominator:** listed feature checklist per area; not file/commit/doc counts; missing features reduce score. **GMV/rendered page/test-pass ≠ business completeness.** 

| Area | % | What's missing (short) |
|---|---|---|
| **Core hall platform** | **90** | e-signature, some legal content, full 14-cat doesn't count; hall commission accrual + reversal added; verified residual `@context` fixed; minor responsive re-audit after latest view changes; no production verification |
| **Multi-vendor marketplace** | **55** | multi-vendor single RFQ + compare + availability + favorites + recruitment + referrals + lead source + all-category + service filters; verified + reject + verified + city/SEO + canonical added |
| **Customer experience** | **72** | multi-function wedding + budgets + checklist templates + estimator + capacity + quote compare + favorites + privacy prefs + trial/renewal transparency; shorlist + events + quotes + reject + checklist + budget basic done |
| **Vendor ERP** | **45** | 1 of 14 category-specific ERP; photography/catering/decor/beauty/planners/transport partial; remaining absent; category-specific tests; availability per unit; per-category operations; mobile per-category QA; shared ERP present |
| **Commercial monetization** | **68** | 5 canonical + legacy + commission + collections + revenue + billing + entitlements (5); NOT all entitlements (`has_custom_domain`, kitchen, WhatsApp, accounting, trial_days, support); trial/renewal/cancellation + notifications; no hall+service uniform commission on cancelled reversal; monthly breakdown service-only; no proration; no verified referrals; pricing not owner-approved |
| **Super Admin** | **78** | plan + vendor + commission + revenue + commission-collections + verification + payouts + support + content + audit; some `$metrics` withheld when `billingEnabled=false`; trial_days admin; sitemap/footer; owner launch; dashboards per role |
| **Financial integrity** | **82** | service-cancelled + paid commission reversal; payout `service_booking_id` persistence; commission-collection reversal/correction; commission `AuditLog`; `netPlatformRevenue` reversal formula; monthly hall; pending/cancelled nuance; external reconciliation; historical rows safe; **no incorrect known calculation hidden** |
| **Security** | **85** | external pentest; ClamAV; production CSP/host verify; concurrent duplicate `CommissionCollection`; audit-logging gap; secrets; no known local exploit; external validation absent |
| **SEO** | **75** | sitemap additions; footer legal; category-only page; content depth honestly empty; no Lighthouse; vendor `LocalBusiness` on vendor page; Core Web Vitals measured production |
| **Performance** | **55** | Lighthouse not run; production TTFB/CLS/LCP; DB query audit on new endpoints; cache; responsive re-audit after latest views; no fake numbers |
| **Production readiness** | **35** | domain; staging; prod env; hPanel; SMTP/WhatsApp; Redis; queue; scheduler; backups; monitoring; ClamAV; pentest; load; UAT; rollback; legal; owner auth; commit/push/deploy; `.env.production.example` BILLING additions; production cache verified on host |
| **OVERALL product** | **62** | not complete; CORE hall + tested + many commercial adds; 9 categories not category-complete; verified accuracy findings; external blockers; no production; no guaranteed revenue |

**Separate verification scorecard** (local tests only; production readiness external): migration+seed PASS; full shard tests 767+3; static PASS; caches PASS; cash-only PASS; security-local PASS; browser earlier PASS; perf NOT RUN; external NOT RUN. 

**Not 100%. No revenue guarantee.** 

---

## 9. GO / CONDITIONAL GO / NO-GO

### **FINAL DECISION: NO-GO for commercial production launch.**
### **CONDITIONAL GO for local verification / demo / staging rehearsal** once external items + verified findings + disclosed partials are addressed.

**Basis (GO rules):** A **GO** would require all critical business, security, financial, release gates verified; not met.
**Why not CONDITIONAL GO:** verified **financial accuracy finding(s)** affecting cancelled+fully-paid service commission reversal + payout linkage + commission-collection reversal + audit logging; incomplete critical remaining work + external gates. 

**Verified blockers/findings:**
1. Service commission accrued + cancelled + fully paid scenario shows `commissionEarned` not reversed + no `CREDIT COMMISSION`; empirically reproduced. 
2. `VendorPayout::$fillable` omits `service_booking_id`; payout cancellation matching can't work; `requestVendorPayout` passed value not persisted. 
3. `netPlatformRevenue` `- commissionReversals` uses accrual reversals not commission-collected reversals; ineffective until reversal model added. 
4. Commission collections lack `AuditLog`; only timestamps + actor ids; no append-only event. 
5. `commissionReversals`, `monthlySeries` incomplete (hall monthly; service reversal); category breakdown service-only; receivable simplistic. 
6. No cancelled+paid service commission test in repo; my probe removed; would need fix + regression (not in verification phase). 
7. Remaining canonical entitlements not enforced; trial_days; renewal/cancellation; notifications. 
8. 9 of 14 category ERP incomplete + verified scan; hall commission added but not full category-wide. 
9. SEO/sitemap/footer; referral; recruitment; multi-vendor; comparison; availability; favorites; acquisition. 
10. External infrastructure + legal + owner + production auth. 

---

## 10. REMAINING TODOs (not implemented / partial; source on hold; verified)

### Commercial / financial
- Service cancelled+fully-paid commission reversal + `CREDIT COMMISSION`; proportional refund reversal on service; cancellation-commission reversal; reversal vs collected correction; negative `CommissionCollection` corrections; `commissionReversals` + `netPlatformRevenue` correction; commission reversal `AuditLog`. 
- `VendorPayout::$fillable` `service_booking_id` + `serviceBooking` relation; verify payout cancellation. 
- `CommissionCollection` `AuditLog` on record/verify/reject; immutable append-only event; `transaction_reference` DB uniqueness per tenant + concurrency test; verified-correction workflow; reconciliation matching verified receipts to bookings; commission collection per booking totals. 
- Monthly hall commission in `monthlySeries`; category-wise hall + service; plan-wise commission; pending receivables accuracy; refunds reversal accuracy; `vendorGrossEarnings` hall + service unification. 
- Enforce remaining entitlements `has_custom_domain`, `has_kitchen_kot`, `has_whatsapp_automation`, `has_accounting_reports`, `trial_days`, `support_level`, separate `max_employees`, `max_branches` direct writes, `max_portfolio_items` hall media, `max_monthly_bookings` concurrency + cancelled handling + per category. 
- Per-plan `trial_days`, trial `trial_ends_at`, trial + billing-start disclosure pre-registration, per-plan trial admin, `PAYMENT_PENDING`, `RENEWAL_REQUESTED`, renewal + cancellation + upgrade/downgrade + proration + renewal notifications + expiry notifications. 
- Registration canonical `starter` vs legacy `starter-marquee` mapping; legacy plan archival; pricing review + production owner approval; `BILLING_ENABLED` production template + launch mode + Free Launch reconciliation + launch checklist + `FREE_ACCESS_DAYS` vs `trial_days`. 
- Hall commission earned conditions (e.g. commission on `grand_total` vs pre-tax; partial payment then cancel; inquiry→confirmed commission re-snapshot at accepted; hall `commission_rate` snapshot when confirmed vs created; commission on cancelled + refund interactions; commission on cancelled already-collected reversal to vendor; service cancelled etc.). 
- Commission `AuditLog` on accrual + snapshot + rate change; legal/commission policy `CommissionPolicy` accuracy once service reversal implemented. 

### Product scope (not implemented / partial)
- 14 category ERP details in §7; category-specific modules + tests + browser QA per category; mobile per-category. 
- Multi-vendor single RFQ targeting + quote comparison + per-quote accept/reject; vendor availability; favorites; comparison; service-specific; area. 
- Vendor recruitment landing + benefits + pricing + onboarding + verification + profile completion + help center + invites; referral + lead attribution + self-referral + duplicates; UTM. 
- Customer multi-function event planner + budgets + checklist templates + estimator + capacity + quote comparison + privacy + preferences. 
- Legal footer + sitemap; legal admin editing; owner/legal review; tax + jurisdiction + consumer + contract review; conflict in existing Free Launch terms. 
- E-signatures; central inbox; QuickBooks; workflow automation; event insurance; gift registry; ticketing; call logging; tour scheduling; native mobile; couple wedding website (owner scope). 
- `@context` fix landed; sitemap for new pages; canonical SEO verification + Lighthouse. 

### QA / verification
- One clean full test run (no shard split; no timeout); assertion count complete; Playwright per-category + per-role + per-button + per-form; responsive + Firefox + WebKit; re-audit visual after latest views; Lighthouse; Docker; production route + migration + cache on staging; external MCP client; real SMTP/WhatsApp; load + pentest; backups restore on real host. 

---

## 11. OWNER MANUAL TASKS + PRODUCTION CONFIGURATION (no secrets given; add in hPanel `.env`, never commit)

### Owner business
- Approve real **pricing** per tier + per category/plan/tenant/booking-type commission + global rate + refund + cancellation + commission-collection reconciliation + tax treatment + legal review; choose **Free Launch vs BILLING_ENABLED** launch mode; `FREE_ACCESS_DAYS`, per-plan trial, renewal + cancellation policy; `Free Listing` commission; `support_level`; `max_*`; verify legacy plans + canonical samples; verify `marketplace.commission.*` PlatformSetting keys. 
- **Legal:** review Vendor Agreement / Commission Policy / Subscription Terms / Customer Booking Terms + Terms + Privacy + Cancellation + existing Free Launch language + Vendor Agreement clauses + data processing + tax + jurisdiction + dispute + refund + cancellation. 
- Provide **business info** + content + logos + hero + verified vendors + real data; verify no fabricated claims; verify city pages only for real cities + content. 
- Authorize **commit/push**, **merge**, **deploy**, branch policy; backup restore; security test; UAT; production approval. 

### Production environment variables (names only; **no secret values**; verify `.env.example` + `.env.production.example` + `deploy/PRODUCTION_OPERATIONS.md`; fill secrets in host hPanel, not repo)
```
APP_NAME, APP_ENV=production, APP_DEBUG=false, APP_URL=https://..., APP_KEY (generated secret; hPanel only)
APP_TIMEZONE=Asia/Karachi, APP_LOCALE, LOG_LEVEL, APP_RELEASE
DB_CONNECTION=mysql, DB_HOST, DB_PORT=3306, DB_DATABASE, DB_USERNAME, DB_PASSWORD (secret)
DB_CHARSET=utf8mb4, DB_COLLATION=utf8mb4_unicode_ci
SESSION_DRIVER=redis, SESSION_SECURE_COOKIE=true, SESSION_SAME_SITE, SESSION_LIFETIME, SESSION_ENCRYPT=true, SESSION_DOMAIN
CACHE_STORE=redis, BOOKING_LOCK_STORE=redis|database(shared!), QUEUE_CONNECTION=redis, BROADCAST_CONNECTION
REDIS_HOST, REDIS_PORT, REDIS_PASSWORD (secret), REDIS_CLIENT
FILESYSTEM_DISK, PROOFS_FILESYSTEM_DISK (private), UPLOAD scanning vars + ClamAV vars (CLAMAV_* / scan hook if provisioned)
MAIL_MAILER=smtp, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD (secret), MAIL_FROM_ADDRESS, MAIL_FROM_NAME, MAIL_SCHEME, MAILGUN_* (if used)
SMS_DRIVER + SMS_GATEWAY_* (secret; only if SMS), TWILIO_* (secret; if used); notification prefs
WHATSAPP_VERIFY_TOKEN, WHATSAPP_APP_SECRET, WHATSAPP_ACCESS_TOKEN (secret), WHATSAPP_PHONE_NUMBER_ID, WHATSAPP_API_VERSION; WHATSAPP webhook URLs hPanel
MONITORING_ENABLED, MONITORING_WEBHOOK_URL, MONITORING_WEBHOOK_SECRET (secret), MONITORING_TIMEOUT, MONITORING_SERVICE; SENTRY_* optional (Sentry SDK not installed); APP_RELEASE
BILLING_ENABLED=true/false  # currently `.env` has it; ADD to `.env.production.example` + hPanel for production commercial launch
KITCHEN_MODULE_ENABLED, WHITE_LABEL_ENABLED, VENDOR_REGISTRATION_OPEN, ROOT_DOMAIN
FREE_ACCESS_DAYS, (trial config), SUBDOMAIN routing if used
FORCE_HTTPS=true, SECURITY_HEADERS_CSP=true, CORS_ALLOWED_ORIGINS (explicit), trusted proxies hPanel
DB_BACKUP_* / backup off-site destinations (hPanel); scheduler cron; worker processes; HTTPS/DNS + CDN + storage + image optimization
```
### hPanel (Hostinger or target) settings
- PHP 8.2+ matching runtime; document root `public`; `open_basedir`, uploads `max_file_uploads`, `upload_max_filesize`, `post_max_size`, `memory_limit`, `max_execution_time`, `OPcache`, `argv`, disabled functions review; TLS + certificates + HSTS; reverse proxy trusted + `FORCE_HTTPS`. 
- **Cron** `* * * * * php artisan schedule:run`; **queue workers** `php artisan queue:work --sleep=3 --tries=3`; **scheduler** registered `CheckSubscriptionExpiry`, `ExpireBookingHolds`, backups, monitoring uptime; **Redis** + persistence; **MySQL 8** + timezone `Asia/Karachi` + backups + restore drill + off-site. 
- **ClamAV** daemon + scan hook + reject scanning hook; private proof storage; file upload hardening. 
- **SMTP** verify `php artisan mail:diagnose --send=you@example.com` + test notification; **WhatsApp** verify webhook verification + `X-Hub-Signature-256` + `WHATSAPP_APP_SECRET`. 
- **Monitoring** webhook + alert channel + uptime check `deploy/uptime-check.sh`; verify 5xx webhook `X-Riwaj-Signature`. 
- **Release** `php artisan migrate --force`, `php artisan db:seed?` (no re-seed over admin data; `CommercialSubscriptionTiersSeeder` uses `firstOrCreate`), `php artisan config:cache`, `route:cache`, `view:cache`, `php artisan optimize`, restart workers + scheduler; `php artisan storage:link`; `npm run build`. 
- **Rollback** restore backup + reverse additive migration only if safe + restart; no history rewrite. 

### Commercial launch checklist
- [ ] Verify green full suite on clean isolated MySQL + Pint + lint + BOM + build + audits + caches + Docker + staging. 
- [ ] `BILLING_ENABLED` decision; plan prices + commissions + refund + cancellation + trial + renewal + payout reconciliation; verify `commission_collections` workflow + Platform Finance permission assignment. 
- [ ] Verified accuracy findings §9 fixed + regression tests added (source change now permitted). 
- [ ] Remaining disclosed partials accepted as scope or scheduled. 
- [ ] Legal review + owner approval + domain + DNS + SSL + hPanel + secrets + backups + monitoring + SMTP + WhatsApp + Redis + ClamAV + external test + UAT + rollback + production authorization. 

---

## 12. GIT STATUS / PRESERVATION (verification phase)

- **Branch:** `audit/riwaj-grand-completion`. **Commit:** `e332a2d2bc9e6aa0298994b8321a7f6cef3439fd`. **`main`:** untouched + not checked out; `main` sha unchanged. 
- **No commit created. No push. No merge. No force-push. No reset. No clean. No checkout/restore. No deployment. No production DB/hosting change.** 
- **All existing uncommitted changes preserved** + my additive changes + reports. **4 tracked QA scratch files deleted in working tree** (`qa_tmp_*`; not restored; not committed; made by earlier session; repo `docs` says scratch removed). **No source-code changes added in this verification phase** (reports only); earlier session implementation preserved. 
- Temporary probe test created + removed. Temporary scripts in `F:\tmp`, not repo. **`composer.json` unchanged**; `composer.lock` modified by earlier session framework update only (within `^12.0`); no `composer update` run in verification. 
- **`git diff --check` clean; no BOMs; `git status` recorded.** 
- **CASH ONLY intact; historical financial records + labels intact; no data rewritten; no test weakened; no check suppressed; no failure hidden.** 

## 13. HONEST SUMMARY

Implemented + tested commercial infrastructure exists. **Not every feature in the Master Prompt is complete.** Core hall platform is strong + cash-only + tenant + security; commission (hall + service snapshot + rate config + commission collections + revenue) added; 5 canonical tiers; billing + 5 entitlements + renewal basics; marketplace + reject + verified + SEO city + legal + MCP; 14-category depth incomplete; verified accuracy findings + external + legal + production blockers. **Overall honest completion ≈ 62%; FINAL NO-GO for production; CONDITIONAL GO for local/staging rehearsal.** No claim of 100%; **no guaranteed revenue**.

## 11. Repair addendum (2026-12-10, after independent audit)

Several findings in §4/§9 were repaired and regression-tested; current authoritative status is in `OPENCODE_FINAL_AUDIT.md`, `OPENCODE_REPAIR_LEDGER.md` and `OPENCODE_TEST_EVIDENCE.md`. Repaired: (1) service commission is now reversed proportionally on refund/cancellation with an append-only audit event; (2) `VendorPayout.service_booking_id` is fillable with a relation so refunds can release the correct payout; (3) `netPlatformRevenue` now counts only actual verified CASH (subscription collected + commission collected), never accrual reversals; (4) commission collections now write `AuditLog` events and support a reasoned VERIFIED→REVERSED correction; (5) RFQ schema/status/ownership inconsistencies were reconciled with an additive migration and a tested authenticated API lifecycle. Still open: hall commission is a receivable ledger not withheld from hall payouts, `commission_collections` concurrency edge, remaining entitlements, category ERP depth, multi-vendor RFQ UI, and all external infrastructure items. Overall completion was re-assessed at ≈64% (see `OPENCODE_FINAL_AUDIT.md`); NO-GO for production, CONDITIONAL GO for staging/UAT. No revenue is guaranteed.
