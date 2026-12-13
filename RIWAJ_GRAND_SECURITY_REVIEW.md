# Riwaj Grand — Security Review

**Date:** 2026-12-12 · **Scope:** repository implementation review of newly added/changed referral, attribution, vendor recruitment, customer planner, subscription, commission, RFQ, entitlement, custom-domain, help, WhatsApp and route changes + targeted regression tests. **No external penetration test was performed. No production system was accessed.**

## Summary verdict

**Not approved for production.** No confirmed critical security defect remains in the reviewed local targeted tests, but full-suite + external security verification remain outstanding. Application implementation does not equal real infrastructure security verification.

## New/changed workflow review

### Referral + attribution
- Unique `referrals.code`, `referral_conversions.referred_user_id`, `identity_hash`, lead type+id uniqueness; DB constraints + transactions.
- Referral ownership created server-side; no client-supplied owner/code assignment on creation; code cannot be reassigned.
- Valid + active + unexpired referral checks; referrer active checks; invalid/malformed codes rejected; normalized codes.
- Self-referral blocked by referrer id + matching normalized email/phone; duplicate conversions + identity + repeated registration protection.
- Registration attribution uses server-captured session/query; hidden/client `first_touch`, `last_touch`, `original_landing_page`, conversion status, tenant/user ids are not accepted.
- `CaptureAttribution` reads only `ref`, `referral`, `referral_code`, `source`, `utm_*`; strips non-attribution query from saved landing; bounds stored strings; sanitizes referrer; no unnecessary sensitive form fields.
- Referral Center returns only current user's referral + conversion aggregates; no competitor/referrer private data.
- Referral Admin requires Super Admin; queries are admin-only; tenant/customer isolation tests added.
- Lifecycle transitions server-checked; no rewards emitted; no payment or payout fields added.

### Vendor recruitment
- Public form validation + rate limit + honeypot + duplicate email/phone + database uniqueness + transaction.
- Category id validated + server-loaded; admin category assignment checks active category.
- Status transitions whitelisted server-side; admin-only mutations + audit events + append-only `AuditLog` + per-record `audit_history`.
- Application approval does not create tenant/user, set verification, marketplace visibility, subscription, payment, commission or role; `converted_tenant_id` only links an already-existing tenant by admin.
- Onboarding checklist cannot imply verification; `marketplace_approved` item is separate; no privilege escalation.
- Uploaded files validated (`jpg/jpeg/png/pdf`, max 5, per-file 5 MB); stored on private `local` disk under `vendor-applications/{application_id}`; no public storage; no fake scan; `scan_status` remains `EXTERNAL_SCAN_REQUIRED` unless real scanner is connected.
- Secure document download route requires Super Admin; `path` prefix + `..` + backslash checks + `nosniff`; no arbitrary file read.
- **ClamAV is not claimed.** Real scan-on-upload + infected-file handling + authorized rescanning remain external.
- Notifications are best-effort; database record remains authoritative; no sensitive document contents in notifications.

### Customer wedding planner
- Every wedding/event/budget/comparison/checklist-template read+write checks `Auth::id()` / owned event / current user; templates are user-owned or explicitly platform `user_id=null` for application reads, but user deletion checks user-owned only.
- Client-supplied ids are re-scoped server-side; `user_id`, `tenant_id`, payment, commission, verification and event ownership cannot be mass-assigned through new methods.
- Budget amounts server-validated numeric min 0; `planned`, `actual`, variance derive server-side; rounding uses two decimals; mixed values supported; templates are not mutated when applied.
- Checklist due dates derive event date + stored offset; no timezone external claim; tests include due-date/template scenarios in repository test additions.
- Vendor comparison uses `CustomerEventVendor` attached ids + `/vendors/compare`; `VendorCompare` requires marketplace-visible only; no private vendor data; max 4; invalid ids ignored; saved comparison removal scoped to owned event; hidden/deleted vendors cannot render private data.
- Event deletion removes new tasks/budgets/comparisons or relies on DB cascade; linked bookings are detached, not deleted; historical financial records preserved.
- Duplicate operations handled where existing `firstOrCreate` + `updateOrCreate` + uniqueness permit; concurrency-sensitive checklist additions rely on event ownership but not all per-event sort operations are serialized; **full concurrency test not completed**.

### RFQ
- Every RFQ target (primary + extra) independently checks target exists + active + marketplace-visible + public/subscription eligibility + category match + no self + no duplicates; DB uniqueness retained where present.
- Single-vendor `VendorQuoteRequest` rechecks marketplace + can-accept + category + no self + active service before insert; locks vendor.
- Expired + non-open checks before + inside transaction for `VendorQuotesBoard`, plus `RFQService::submitBid`; status rechecked under row lock.
- Own + targeted vendor scoping; competitor bids not shown; vendor cannot award; only owning customer can award; cross-tenant checks tested in repo.
- `RFQService::markViewed` uses authenticated tenant; no tenant id accepted from browser.
- **Full new expired test + full multi-vendor test output must be checked before claiming.**

### Subscription + finance
- Pending requests cannot apply plans; only `AdminDashboard::approveSubscriptionPayment` + `SubscriptionService` authorized Super Admin `autoApprove` paths can apply after verified CASH policy.
- `AdminDashboard::approveSubscriptionPayment` re-checks payment PENDING + `APPROVED` + tenant + payment state under `lockForUpdate`; already `APPROVED` returns idempotently; concurrent locks; rejected/cancelled cannot approve; unauthorized route `super.admin`.
- `SubscriptionService::upgradeSubscription` / `downgradeSubscription` / `renewSubscription` lock tenant; create PENDING payment; preserve current plan/expiry until approval; record payment method `CASH`; billing-cycle server choice; amount recalculated server-side; previous plan id server-read; requested effective date server-stored; no proration invented.
- `SubscriptionPayment` `status`, `lifecycle_state`, effective fields are not accepted from browser registration; administration sets server-side only.
- `SubscriptionHistory` + `AuditLog` record requested/payment-pending/approved/rejected/renewal/cancellation/plan-change events; append-only `AuditLog`; historical records retained.
- `requestCancellation` / `resumeSubscription` scoped tenant + authorized Livewire + transaction + audit; no data deletion.
- `CommissionCollectionService` amount server-rounded + positive; `CashOnlyPayments::assert`; normalized unique per tenant reference + DB unique; `lockForUpdate`; tenant scope; exact replay checks amount + linked booking + payment + rejected/reversed state; incompatible `service_booking_id` rejected + verified to belong to tenant; `service_booking_id`, not user input tenant.
- `PlatformRevenueService::monthlySeries` uses `SubscriptionPayment.approved_at` cash-verification date with legacy `created_at` fallback only for historical `approved_at=null`, not rewriting history; APPROVED only; reversal reporting uses real records.
- No hall-commission withholding/payout change; no real cash reconciliation to an external account claimed.

### Entitlements
- Server-side `planAllows`, `max_staff`, `max_monthly_bookings`, `max_halls`, `max_branches`, `max_portfolio_items`, `max_employees`, `max_hall_media`, `has_custom_domain`, `has_whatsapp_automation`, `has_kitchen_kot`, `has_accounting_reports`, `support_level`.
- `max_employees` separate from `max_staff`; created in additive migration; `StaffManager::createStaffMember` rechecks `canAddStaff` + `canAddEmployee` inside tenant row-lock transaction; existing records not deleted on lower plan.
- `max_monthly_bookings` authoritative rechecks in booking services under tenant lock (repo tests + full verification still required).
- `max_hall_media` counts images + videos across owned halls; `addImage`, `addVideo`, `uploadImages`, `uploadVideos`, `save` enforce server-side; pre-existing over-limit data preserved. Hardcoded historical per-hall `max:100` image + `max:30` video caps still exist and may be stricter than an unlimited plan; **review before claiming no additional cap**.
- `support_level` maps seeded `community` / `email` / `priority` / `dedicated` to support-priority ceilings; no invented SLA. Customers + vendor checks server-side.
- `has_whatsapp_automation` checked server-side per `rsvp->tenant_id` + provider configuration `services.whatsapp.access_token` + `phone_number_id`; no outbound message without real provider + entitlement + event consent verification. **Approved templates + consent + real provider test pending.**
- `has_custom_domain` + `custom_domain` + `custom_domain_verified_at`; request/reserve checks plan + uniqueness + format + lock + audit; `markVerified` requires caller to attest **real external DNS + TLS + server verification**; no automatic DNS claim; `forDomain` only returns verified; plan downgrade doesn't delete existing domain but `WhiteLabelSite` rechecks `planAllows` on render. **Actual host routing + provisioning not complete.**
- Custom-domain admin checkbox + audit view; no production changes.

### Help + public/private SEO
- Help articles are maintainable `config/help.php`, not fabricated articles; every article route checked in test; FAQs factual; no dead links; contextual help links added.
- Public recruitment only exposes recruitment + marketplace-visible/public verified content; no private customer/vendor data.
- Existing private/admin/vendor routes remain protected; no production public/private SEO regression verified in full.
- Public vendor recruitment duplicate applications return controlled validation; no private document public route.

## Confirmed issues fixed in this session (2026-12-12)
1. Premature subscription activation in upgrade/downgrade paths (preserved/repaired) with pending verified CASH approval.
2. Additional RFQ target checks + no self + category + active/visible/subscription + duplicate protections.
3. Expired RFQ bid blocking in UI + server + transaction + `RFQService`.
4. Commission duplicate reference conflict + incompatible booking/payment details + rejected/reversed reuse + linked tenant check + idempotent exact replay.
5. Revenue `approved_at` reporting + month boundary correctness preserved; historical fallback documented.
6. Customer planner + referral/attribution + recruitment + help + subscription + entitlements additive features listed elsewhere.
7. **Real bug fixed:** `SubscriptionService::requestCancellation()` transaction closure did not capture `$actorUserId`, causing undefined-variable failure and preventing cancellation history write (caught by `SubscriptionLifecycleTest`, fixed and re-verified passing).
8. **Hardened:** vendor recruitment document download now uses canonical `realpath` containment (application directory + local-disk root) and safe filename sanitization; dedicated authorization/path-traversal/missing-file/private-storage tests added and passed.
9. **Fixed:** `database/migrations/2026_12_26_000004_add_subscription_lifecycle_history.php` missing `DB` facade import (would break migration).
10. **Fixed:** registration attribution/referral capture guarded by `request()->hasSession()` for non-session contexts (caught by tests).
11. **Hardened:** `CustomerEventWorkspace` saved comparisons now render only currently marketplace-visible vendors (stale/deleted vendors filtered from rendered comparison IDs).
12. **Verified (independent code inspection, 2026-12-12):** every RFQ target passes `RFQService::assertEligibleTarget` inside the create transaction: `Tenant::marketplaceVisible()` (active + APPROVED verification + ACTIVE/TRIAL/GRACE subscription inside grace boundary + marketplace flag), matching vendor category, and self-target rejection. Tests assert real outcomes (`RFQ::count() === 0` on hidden/mismatched/expired target, single `RfqTarget` row for duplicates), not just component errors.
13. **Verified:** `CommissionCollectionService` uses `DB::transaction` + `lockForUpdate` for record/verify/reject/reverse, writes `AuditLog` for every transition, and a DB unique index `commission_collections_tenant_reference_unique (tenant_id, transaction_reference)` backs the application-level conflict check.
14. **Verified (design):** `AdminDashboard::approveSubscriptionPayment` locks the payment row then the tenant row and treats an already-APPROVED payment idempotently, so concurrent approvals serialize; idempotency is covered by test, true multi-process concurrency is not empirically tested.
15. **Fixed:** `Tenant::canAddHallMedia()` quota used `max(1, $additional)`, so a full media portfolio wrongly reported "cannot add 0"; now `max(0, ...)` (negatives still clamped, so no quota bypass).
16. **Dependency audit (2026-12-12):** `composer audit` reports 6 medium advisories in `laravel/framework` (e.g. GHSA-4829-mfp9-g3rr, GHSA-mgcq-m6gm-6rf9); upgrade not performed in this session (needs controlled `composer update` + full retest). `npm audit --omit=dev` → 0 vulnerabilities.

## Remaining verification
- Run full sharded backend + frontend + MySQL + concurrency + Playwright suites; no claim currently.
- Run `composer audit`, `npm audit`, Pint, static analysis, route/sitemap, migration fresh + upgrade tests, PHP syntax.
- External pentest, real WAF/CSP/CSRF/session/rate-limit + upload scanning + tenant isolation in production-like environment.
- RBAC matrix across all newly added routes + direct API + Livewire + service calls; IDOR; mass assignment; XSS; SQLi; CSRF; SSRF; file traversal; secrets; audit integrity.
- Concurrency tests for referral conversion, recruitment duplicate, subscription approval, commission reference, staff/employee/hall-media/booking quota, custom-domain reservation, checklist due dates, vendor comparison stale ids.
- ClamAV, SMTP, WhatsApp, Redis, backups, monitoring, real staging + production domain + TLS + host routing.

## Out of scope / not added
No payment gateway. No production writes. No secrets. No `git reset` / `git clean` / destructive checkout. No commit/push/merge/deploy. No invented legal/policy/reward/pricing/commission terms.
