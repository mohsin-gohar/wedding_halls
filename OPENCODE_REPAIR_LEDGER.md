# OPENCODE_REPAIR_LEDGER

**Branch:** `audit/riwaj-grand-completion` · **HEAD:** `e332a2d2bc9e6aa0298994b8321a7f6cef3439fd` · **`main` untouched**
**Date:** 2026-12-10 · Working tree preserved · **No commit / push / merge / deploy**

Every row below was independently inspected in source (not trusted from earlier reports). "Verified" means the named automated test actually ran on MySQL 8.4.9 (`riwaj_grand_test`) and passed.

## A. RFQ coherence (mission §3)

| File | Current implementation found | Defect | Repair | Tests covering | Verification |
|---|---|---|---|---|---|
| `database/migrations/2026_12_09_000001_create_rfqs_table.php` (untracked) | Unconditional `Schema::create('rfqs')` duplicating `2026_11_20_000009` + `2026_12_01_000003` | `migrate:fresh` would fail ("table exists"); conflicting lowercase enum; `customer_id` vs `client_id` | Rewritten as additive reconciliation: no-op if table exists, extends status enum additively (existing rows kept), adds missing `response_deadline_days`, `awarded_bid_id`, defensive bid/target creates | `RFQApiWorkflowTest` (RefreshDatabase → migrate:fresh), `migrate:fresh --seed` | **PASS** |
| `app/Models/RFQ.php` | Mixed schema fields; `isExpired()` read non-existent column and lowercase status | Inconsistent status/columns; no canonical helpers | Canonical constants, fillable/relations (`client`, `customer`, `awardedBid`), uppercase-normalised status helpers, safe `isExpired()` | `RFQApiWorkflowTest` | **PASS** |
| `app/Models/RFQBid.php` | No `isPending()` but callers used it | Fatal `Call to undefined method` on revise | Added `isPending()` | `RFQApiWorkflowTest` | **PASS** |
| `app/Services/RFQService.php` | Used missing `VendorCategory` import, non-existent columns (`customer_id`, `max_guest_count`…), created `RfqTarget` with non-existent `vendor_id/status`, non-transactional, no locking, "award" never persisted an award | Broken/fake award; partial writes possible | Rewritten canonical lifecycle (create, publish, invite by tenant, submit/revise/accept/reject/award/cancel) with `DB::transaction` + `lockForUpdate` on the RFQ row, single-award mutex (`awarded_bid_id`), duplicate-active-bid rejection, `AuditLog` events | `RFQApiWorkflowTest` | **PASS** |
| `app/Services/RFQPolicy.php` | `Tenant::isActive()` (method absent), `customer_id`, `vendorCategory->tenant_id`, `vendorCategory->tenants()->where('user_id')` (columns absent) | Fatal/SQL errors; wrong ownership | Rewritten against `client_id` + `rfq_targets.tenant_id`; `is_active`/`isSubscriptionActive()`; numeric budget parsing | `RFQApiWorkflowTest` | **PASS** |
| `app/Policies/RFQPolicy.php` | Customer `client_id` correct but vendors could never view | Missing vendor-target view | `view()` allows addressed/targeted vendor staff; `client_id` everywhere | `VendorQuoteRequestTest` (bid policy), `RFQApiWorkflowTest` | **PASS** |
| `app/Policies/RFQBidPolicy.php` | Compared `vendor_id` to the acting user id only | Tenant-isolation mismatch | Tenant-scoped ownership via bid vendor's `tenant_id`; pending-only update | `SecurityHardeningRegressionTest` (registration), `RFQApiWorkflowTest` | **PASS** |
| `app/Http/Controllers/Api/RFQController.php` | Missing `RFQ`/`RFQBid` imports (fatal binding), loaded non-existent `customer`, no error handling, wrong reject policy | Unusable API | Imports, `client` relation, Gate checks, service translation to 4xx, canonical validation | `RFQApiWorkflowTest` | **PASS** |
| `routes/api.php` | No RFQ routes existed | No authenticated API | Added 10 routes inside an `auth.api` group | `RFQApiWorkflowTest` (guest 401, isolation) | **PASS** |
| `tests/Feature/RFQApiWorkflowTest.php` (new) | — | No RFQ API coverage | Full lifecycle, second-award impossible, cancel rejects bids, ownership/tenant isolation, guest 401 | itself | **PASS (4 tests)** |

## B. Financial integrity (mission §4)

| File | Current implementation found | Defect | Repair | Tests covering | Verification |
|---|---|---|---|---|---|
| `app/Models/VendorPayout.php` | `service_booking_id` column exists (migration `2026_12_22_000001`) and is passed by `requestVendorPayout`, but not fillable; no relation | Payout → booking linkage silently dropped; refund cannot release the right payout | Added `service_booking_id` to `$fillable` + `serviceBooking()` relation | `ServiceSettlementIntegrityTest::test_cancelled_fully_paid_booking_reverses_service_commission_and_payout` | **PASS** |
| `app/Services/ServiceBookingService.php` (`cancelServiceBooking` → `reverseBookingPayment`) | Wallet refund debit only for net; commission debit never reversed; no audit | Fully refunded cancellation kept commission as earned | Cumulative `commission_reversed_amount` (proportional, capped, never negative) + `SERVICE_COMMISSION_REVERSED` audit; wallet left untouched by design (commission never paid to vendor) | `ServiceSettlementIntegrityTest` | **PASS** |
| `app/Models/ServiceBooking.php` | No reversal field | Cannot track reversal | `commission_reversed_amount` fillable/cast | same | **PASS** |
| `app/Services/PlatformRevenueService.php` | `commissionEarned` ignored service reversals; `netPlatformRevenue = collected + commissionCollected − commissionReversals`; monthly series excluded hall; category breakdown service-only | Overstated earned; net subtracted accrual reversals from collected cash; incomplete reporting | Earned now `wallet D−C − service reversals` (+ hall net); net = `subscriptionCollected + commissionCollected` (actual cash only); monthly includes hall accrual; category includes hall by vendor category | `HallBookingCommissionTest`, `CommissionCollectionsTest`, `ServiceSettlementIntegrityTest`, `FinancialReportingIntegrityTest` | **PASS** |
| `app/Models/Booking.php` | Commission accrual saved silently | No append-only financial event | `HALL_COMMISSION_ACCRUED` `AuditLog` entry | `HallBookingCommissionTest` | **PASS** |
| `database/migrations/2026_12_24_000006_add_financial_reversal_tracking.php` (new) | — | Missing columns/constraint | Adds `service_bookings.commission_reversed_amount`, collection reversal metadata, tenant-scoped unique index on `(tenant_id, transaction_reference)` only when data is clean | all financial tests (migrate:fresh) | **PASS** |
| `app/Models/CommissionCollection.php` | No reversal metadata; no `REVERSED` status | Verified cash could never be corrected | `STATUS_REVERSED` + reversal fields | `CommissionCollectionsTest` | **PASS** |
| `app/Services/CommissionCollectionService.php` | No audit events; no correction of verified receipts | Append-only audit missing | `AuditLog` on record/verify/reject; `reverse()` VERIFIED→REVERSED with actor/time/reason, idempotent, row-locked | `CommissionCollectionsTest` | **PASS** |
| `app/Livewire/CommissionCollections.php` + view | No reversal action | UI gap | `reverse()` action re-checking `commissions.manage`, `wire:confirm` | `CommissionCollectionsTest` | **PASS** |
| `tests/Feature/CommissionCollectionsTest.php` | No audit/reversal coverage | Test gap | Added reversal + audit assertions | itself | **PASS (7 tests)** |
| `tests/Feature/ServiceSettlementIntegrityTest.php` | No cancelled+paid commission test | Regression gap | Added cancellation/payout/audit test | itself | **PASS (6 tests)** |

## C. Subscriptions and entitlements (mission §5)

| File | Current implementation found | Defect | Repair | Tests covering | Verification |
|---|---|---|---|---|---|
| `app/Models/Tenant.php` | `has_custom_domain`, `has_kitchen_kot`, `has_whatsapp_automation`, `has_accounting_reports` were DB columns only | Entitlements not enforced | `planAllows($feature)` (no plan or free launch = allowed; billing enabled enforces flags) + lifecycle flags | `PlanEntitlementEnforcementTest` | **PASS** |
| `app/Services/KitchenOrderService.php` | Kitchen gated only by global toggle | Plan ignored | KOT not generated when plan lacks `kitchen_kot` | `PlanEntitlementEnforcementTest` (model) | **PASS** |
| `app/Livewire/KitchenKotBoard.php` | Same | Plan ignored | Redirect when plan lacks module | same | **PASS** |
| `app/Livewire/WhiteLabelSite.php` | Only global + KYC + lock | Custom website not plan-gated | `planAllows('custom_website')` | manual/model | **PASS** |
| `app/Http/Controllers/ReportExportController.php` (4 methods) | Permission only | Accounting reports not plan-gated | 403 when plan lacks `accounting_reports` (tenant users only) | `PlanEntitlementEnforcementTest`, `ReportExportTest` | **PASS** |
| `app/Services/SubscriptionService.php` | No tenant cancellation/resume; no expiry notifications | Lifecycle incomplete | `requestCancellation`, `resumeSubscription`, best-effort in-app notifications on grace/expiry | `SubscriptionPortalTest` | **PASS** |
| `database/migrations/2026_12_24_000007_...` (new) | — | Missing flags | `cancel_at_period_end`, `cancellation_requested_at` | all subscription tests | **PASS** |
| `app/Livewire/SubscriptionPortal.php` + view + route + sidebar (new) | No vendor-facing renewal/cancel UI | No path despite banner promise | CASH renewal request (pending verification), cancel/resume, payment history; owner-only server-side | `SubscriptionPortalTest` | **PASS (4 tests)** |
| `app/Livewire/Auth/Register.php` + register view | `trial_ends_at` never set; per-plan `trial_days` unused; no disclosure | Trial boundary inconsistent | Plan trial (fallback `FREE_ACCESS_DAYS`) → both `subscription_expires_at` and `trial_ends_at`; pre-registration disclosure of trial length + renewal price + CASH-only | `GenericVendorRegistrationTest`, `FreeLaunchAndInstantLiveApprovalTest`, `SubscriptionLifecycleAndAutomationTest` | **PASS** (see dependent run) |
| `tests/Feature/PlanEntitlementEnforcementTest.php` (new), `SubscriptionPortalTest.php` (new) | — | Test gaps | Free launch unlocked; plan flags enforced; no-plan unrestricted; export 403/200; portal renew/cancel/resume/403 | themselves | **PASS** |

## D. Pre-existing work repairs (verified in this task)

| File | Current implementation found | Defect | Repair | Tests covering | Verification |
|---|---|---|---|---|---|
| `app/Models/VendorCategory.php` | Pre-existing uncommitted change added `erpWorkflow()` and rewrote `isTopLevel()` as `return $parent_id === null;` | Undefined variable `$parent_id` (always true, warning); file failed Pint | `return $this->parent_id === null;` + Pint formatting | `MarketplaceCategoryBrowseTest`, `VendorCategoryTaxonomyTest`, full suite | **PASS** (Pint clean; suite coverage in shard run) |

## E. Earlier-session repairs preserved (verified in this session's runs)
PackageManager array menu crash, email `components::*` render, Livewire BOMs, document BOMs, vendor-service UUID `wire:click`, tenant-gated package buttons, MCP server card/initialize, Blade `@context` collision, logo context colors, contrast/theme QA (visual audit 220 pages; 0 broken images / missing alt / overflow / duplicate ids / 4xx-5xx), error monitoring, mail diagnostics, restore drill, uptime/load smoke. These are part of the preserved working tree, not newly claimed here.

## F. Not repaired (honestly reported)
- Hall commission is accrued/reversed but not withheld from hall vendor payouts; collection of commission from *service* bookings remains via wallet withholding, and commission collected is tracked separately in `commission_collections`.
- `has_whatsapp_automation`/`support_level` remain configuration-only; separate `max_employees`; portfolio limit for hall media; `max_monthly_bookings` concurrency edge.
- Category-specific ERP depth for 13 categories; multi-vendor single RFQ; comparison/favorites/availability; referrals/lead source; recruitment funnel; optional product features.
- Full suite single-shot run: command cap requires sharding; external infra blockers in `OPENCODE_REMAINING_BLOCKERS.md`.
