# OPENCODE_REMAINING_BLOCKERS

**Branch:** `audit/riwaj-grand-completion` · **HEAD:** `e332a2d2bc9e6aa0298994b8321a7f6cef3439fd` · **`main` untouched**
**Date:** 2026-12-10 · **No commits / pushes / merges / deploys** · Uncommitted work preserved

Legend: **B** = blocked by environment/external owner · **O** = owner decision required · **P** = remaining product work (not approved-core blocking locally) 

## 1. Environment / external infrastructure (B)

| # | Blocker | Needed |
|---|---|---|
| 1 | Domain `riwajgrand.com` not owned (DNS NXDOMAIN earlier) | Real domain + DNS + TLS |
| 2 | No staging environment | Staging host + UAT + rollback drill |
| 3 | No production host verification | hPanel/VPS configuration (§ `OPENCODE_PRODUCTION_READINESS.md`) |
| 4 | SMTP not configured (`MAIL_MAILER=log` locally) | Real SMTP credentials in host env |
| 5 | WhatsApp Cloud API not configured | `WHATSAPP_*` secrets + Meta app + webhook |
| 6 | Redis not provisioned locally | Redis service for production cache/queue/session |
| 7 | ClamAV absent | Daemon + upload scanning hook |
| 8 | Monitoring/alert delivery not provisioned | Webhook channel + uptime monitor |
| 9 | Backup automation + off-site storage not on a real host | Host backup policy; restore drill done locally only (`riwaj_grand_dev → riwaj_restore_drill`) |
| 8b | External penetration test | Authorized security engagement |
| 9b | External load test / Lighthouse | Tooling/infra (Lighthouse not installed here) |
| 10 | Full suite single-shot run > 60 min command cap | CI (MySQL 8) with longer timeout; shard verification used locally |
| 11 | Docker CLI absent | Docker verification of `Dockerfile`/`docker-compose.yml` |
| 12 | MCP real client connection | MCP SDK/inspector; protocol tests only |

## 2. Owner decisions (O)

| # | Decision | Why it blocks |
|---|---|---|
| 1 | Final production prices for each tier and commission rates per category/plan/tenant/booking type | Seeded values are editable **samples**, not approved commercial policy |
| 2 | Launch mode: Free Launch (`BILLING_ENABLED=false`) vs paid billing (`true`) | Existing launch-promotion text conflicts with paid plans until reconciled |
| 3 | Refund / cancellation / commission-reversal policy on the vendor side | Determines vendor money flow on cancellation (see finding F1) |
| 4 | Legal review of Terms, Privacy, Cancellation, Vendor Agreement, Commission Policy, Subscription Terms, Customer Booking Terms | Templates match implementation but are not legal advice |
| 5 | Tax/regulatory treatment (PRA/SRB/FBR), jurisdiction, dispute process | Not invented by engineering |
| 6 | Scope pick among optional ideas (e-signatures, inbox, QuickBooks, gift registry, mobile apps, …) | Not approved core; must not be silently expanded |
| 7 | Explicit authorization to commit / push / merge / deploy | Required by the rules |

## 3. Remaining product gaps (P; verified in source)

| # | Gap | Evidence |
|---|---|---|
| 1 | Category-specific ERP depth: only Wedding Halls is genuinely complete; Photography/Catering/Decoration/Beauty/Planners/Transport are partial (read-only dashboards / shared modules); Entertainment, Invitations, Clothing, Equipment, Cakes, Travel & Hospitality, Event Services rely on generic shared ERP | `OPENCODE_FINAL_AUDIT.md` §category matrix |
| 2 | Multi-vendor single RFQ (one request → many vendors) + quote comparison UI | `VendorQuoteRequest` creates one target; `RfqTarget` supports many |
| 3 | Vendor availability filter, vendor favorites, side-by-side comparison on the marketplace | `PublicVendors` filters lack them |
 | 4 | Customer multi-function single wedding workspace, budget line items, checklist templates, capacity guide, standalone quote comparison | `CustomerEventWorkspace` partial |
| 5 | Referral attribution + lead-source tracking (UTM/referrer), self-referral prevention | No schema support |
| 6 | Vendor recruitment funnel (benefits/pricing/onboarding/verification checklist/invite links/help center) | Only `/services` hall-focused page |
| 7 | Subscription `PAYMENT_PENDING`/`RENEWAL_REQUESTED` persisted states, proration on upgrade/downgrade, per-plan `trial_days` in admin, trial disclosure per selected plan | Portal now covers renewal/cancellation/resume; these remain |
| 8 | Remaining entitlements: `has_custom_domain` (enforced for white-label site only when billing enabled), `has_whatsapp_automation` (not enforced), `support_level` (configuration only), separate `max_employees`, `max_monthly_bookings` concurrency edge, portfolio limit for hall media | `OPENCODE_FINAL_AUDIT.md` §entitlements |
| 9 | City/city-category + new legal pages absent from `sitemap.xml`; legal pages not in global footer | `routes/web.php` sitemap block |
| 10 | E-signatures, central email inbox, QuickBooks export, event insurance, workflow automation, gift registry, ticketing, call logging, tour scheduling, native mobile apps, couple wedding website | Previously verified missing; owner scope decision |
| 11 | Lighthouse / Firefox / WebKit browser coverage | Environment |
| 12 | Hall commission is tracked (accrual/reversal) but not withheld from any hall vendor payout; it is a receivable ledger, not a cash-collected figure | `bookings.commission_*`; `PlatformRevenueService` |

## 4. Repairs completed in this task (no longer blockers)

See `OPENCODE_REPAIR_LEDGER.md`: RFQ duplicate migration, RFQ schema/status/ownership alignment, API RFQ routes + workflows, `VendorPayout` linkage, service commission reversal, `netPlatformRevenue`, commission collection audit + reversal, hall/service commission reporting, plan entitlements for kitchen/reporting/white-label, subscription portal (renew/cancel/resume), trial `trial_ends_at` + disclosure, expiry notifications.

## 5. Honest caveat

Passing tests do not mean every business module is complete. The category ERP depth, optional feature scope, external infrastructure and owner decisions above are real remaining work.
