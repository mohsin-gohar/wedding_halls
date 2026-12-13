# RIWAJ_GRAND_REMAINING_WORK_LEDGER

**Branch:** `fix/riwaj-grand-remaining-completion-20261210`  
**Base:** `9db0533a471fa3cbdacef0fa2ea2f081073960c7`  
**Updated:** 2026-12-12 (this session)  
Statuses: COMPLETE · PARTIAL · BLOCKED · NOT STARTED · NOT VERIFIED · OUT OF SCOPE.

## Completed (verified in this branch)

| Item | Files / notes | Evidence (this session unless noted) | Status |
|---|---|---|---|
| Subscription plan change requires verified CASH approval (no premature activation) | `app/Services/SubscriptionService.php`, `app/Livewire/SubscriptionPortal.php`, `app/Livewire/AdminDashboard.php` | `SubscriptionChangeApprovalTest` (5) passed 2026-12-10; `SubscriptionLifecycleTest` (2) passed 2026-12-12 | COMPLETE |
| Per-target RFQ vendor eligibility (category, visibility, active, subscription, no self, no duplicates) | `app/Services/RFQService.php`, `app/Livewire/VendorQuoteRequest.php` | `MultiVendorRfqTest` (8) passed 2026-12-10; RFQ regression batch 2026-12-12 (see test evidence) | COMPLETE |
| RFQ expiry/viewed/responded/awarded states + expired bid blocking (UI + server + transaction) | `app/Livewire/VendorQuotesBoard.php`, `resources/views/livewire/vendor-quotes-board.blade.php`, `app/Services/RFQService.php` | Code review + existing RFQ tests; no dedicated expiry-only test added (gap) | PARTIAL |
| Duplicate commission reference conflict/idempotency/tenant/booking validation | `app/Services/CommissionCollectionService.php` | `CommissionCollectionsTest` passed 2026-12-10 (9) and rerun 2026-12-12 batch (see evidence) | COMPLETE |
| Subscription cash revenue recognised on approval date | `app/Services/PlatformRevenueService.php` | `PlatformRevenueDatesTest` (2) passed 2026-12-10 | COMPLETE |
| Marketplace availability filter + vendor availability manager | `VendorAvailabilityService`, `VendorAvailabilityManager`, `PublicVendors` | `VendorAvailabilityTest` (5) passed 2026-12-10 | COMPLETE |
| Vendor side-by-side comparison | `VendorCompare`, view, route | `VendorCompareTest` (4) passed 2026-12-10 | COMPLETE |
| Sitemap + footer legal discoverability | `routes/web.php`, `public.blade.php` | `SitemapAndLegalDiscoverabilityTest` (3), SEO (4) passed 2026-12-10 | COMPLETE |
| Customer multi-function wedding planner (parent wedding, per-function details, budget lines planned/actual, checklist templates, progress, ownership) | `app/Livewire/CustomerWeddingPlanner.php`, `app/Livewire/CustomerEventWorkspace.php`, models/migration/views | `CustomerMultiFunctionWeddingPlannerTest` (4, 27 assertions) passed 2026-12-12 | COMPLETE |
| Referral/UTM/lead attribution (unique codes, self-referral block, duplicate identity, first/last touch, server-captured attribution, admin reporting) | `ReferralService`, `AttributionService`, `CaptureAttribution`, `ReferralCenter`, `ReferralAdmin`, migration/config/models | `ReferralAttributionTest` (5, 35 assertions) passed 2026-12-12 | COMPLETE (rewards disabled) |
| Vendor recruitment funnel (public form, honeypot, dedupe, admin review/statuses/checklist/assignment, audit, private docs, secure admin download) | `VendorRecruitment*`, `VendorRecruitmentService`, `VendorRecruitmentDocumentController`, migration/models/views | `VendorRecruitmentTest` (5, 27 assertions) + `HelpCenterTest` (2, 10 assertions) passed 2026-12-12; `VendorRecruitmentDocumentDownloadTest` (6, 17 assertions) passed across reruns 2026-12-12 | COMPLETE |
| Help Center (real routes only, searchable, contextual links) | `app/Livewire/HelpCenter.php`, `config/help.php`, view/layout links | `HelpCenterTest` passed 2026-12-12 | COMPLETE |
| Subscription lifecycle persistence/history (requested/pending/approved/rejected/applied/effective/cancellation) | `SubscriptionLifecycleService`, `SubscriptionHistory`, migration 000004, `SubscriptionService`, `AdminDashboard` | `SubscriptionLifecycleTest` (2, 36 assertions) passed 2026-12-12 after fixing `requestCancellation` actor capture bug | COMPLETE |
| Entitlements (staff/employee/media/booking limits, support priority cap, WhatsApp config+plan gate, custom-domain reservation/verification workflow) | `Tenant`, `StaffManager`, `HallMediaManager`, `SupportCenter`, `WhatsAppWebhookController`, `CustomDomain*`, migrations/models/views | `RemainingEntitlementsTest`/`CustomDomainProvisioningTest`/`WhatsAppAutomationEntitlementTest` exist but **not executed in 2026-12-12 batch** (time/migration bottleneck) | PARTIAL (code present, tests not rerun this session) |

## Fixes applied in this session (2026-12-12)

- Fixed session-guard crash path for referral/UTM capture on registration flows (`request()->hasSession()` guards in `CustomerRegister`, `Auth\Register`).
- Fixed `SubscriptionService::requestCancellation()` closure missing `$actorUserId` (real bug found by test).
- Hardened vendor recruitment private-document download with canonical realpath containment and safe filename sanitization; added dedicated tests.
- Fixed migration `2026_12_26_000004_add_subscription_lifecycle_history.php` missing `DB` facade import.
- Fixed `CustomerEventWorkspace` to render only currently marketplace-visible saved comparison vendors (stale/deleted vendors filtered at render time).

## Remaining / blocked / not verified

| # | Item | Status | Blocker / next action |
|---|---|---|---|
| 1 | RFQ expiry dedicated test coverage | PARTIAL | Add/execute expiry-state Livewire/service test |
| 2 | Proration | BLOCKED | Owner must approve proration policy; no credit math implemented |
| 3 | Referral rewards/expiration policy | BLOCKED (rewards disabled) | Owner decision required before enabling any reward |
| 4 | Hall commission cash collection / withholding / payout policy | BLOCKED | Owner policy required; no withholding/payout change made |
| 5 | Custom domain real DNS/TLS/server provisioning | BLOCKED | External infra; repo-side reservation/verification workflow only |
| 6 | WhatsApp real provider/templates/consent | BLOCKED | Real Meta config + approved templates required; code gated off without config+entitlement |
| 7 | ClamAV/real malware scanning for recruitment uploads | BLOCKED | External scanner; files private and marked `EXTERNAL_SCAN_REQUIRED` |
| 8 | Full backend suite in safe batches (all 140 feature classes + unit) | NOT VERIFIED | Migration-per-test bottleneck (~3 min/class observed) prevented full run; targeted batches recorded in `RIWAJ_GRAND_TEST_EVIDENCE.md` |
| 9 | Frontend lint command | NOT STARTED / N/A | No `lint` script in package.json; `npm run build` passed |
| 10 | Playwright/Firefox/WebKit/Lighthouse/external pentest/load/Redis/SMTP/backups/monitoring/staging | BLOCKED / NOT VERIFIED | External infrastructure and credentials |

## Do-not-do

- Do not auto-deduct hall commission or change payout policy without owner approval.
- Do not enable WhatsApp automation without real provider configuration and consent/template approval.
- Do not implement proration/reward/commission rates without owner approval.
- Do not claim 100% completion while items above remain.
- Do not commit/push/merge/deploy. Preserve all local work.
