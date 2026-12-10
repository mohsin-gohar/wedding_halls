# REMAINING_BLOCKERS

**Branch:** `fix/riwaj-grand-remaining-completion-20261210` · Date 2026-12-10

## 1. Remaining product work (not blockers to local verification)
4. Customer multi-function wedding workspace (functions, budget line items, checklist templates, capacity guide).
5. Referral codes, UTM/lead attribution, recruitment funnel and onboarding journey.
6. Persisted `PAYMENT_PENDING`/`RENEWAL_REQUESTED`, proration and upgrade/downgrade effective dates.
7. Remaining entitlements: `has_whatsapp_automation`, `support_level`, separate `max_employees`, hall media portfolio limit, custom-domain audit across all provisioning.
8. Hall commission cash collection policy/withholding from payouts (owner policy) and reconciliation against a real cash account.
9. Sitemap entries for city and legal pages; global-footer legal links.
10. Category ERP depth for all 13 non-hall categories (shared workflow engine exists; bespoke modules do not).
11. Multi-vendor RFQ selection wizard and quotation comparison UI (backend supports many targets).
12. Availability filter and side-by-side vendor comparison.
13. Optional features (e-signatures, inbox, QuickBooks, insurance, automation, registry, ticketing, call logging, tours, mobile apps, couple website) — scope not approved.

## 2. Owner decisions required
- Real subscription prices and commission rates; launch mode (Free Launch vs `BILLING_ENABLED=true`).
- Refund/cancellation/commission reversal and payout policy.
- Legal review of all templates and tax/regulatory treatment.
- Referral reward policy (not invented).
- Which optional features are in scope.
- Explicit authorization to commit/push/merge/deploy.

## 3. External infrastructure blocked
Domain/DNS/TLS, staging + production hosts, SMTP, WhatsApp Cloud API, Redis, ClamAV, monitoring alert channel, off-site backups + host restore drill, external pentest, load test, Lighthouse, Docker, Playwright engine installs, full-suite CI timeout. Real credentials and accounts are owner-controlled.

## 4. Environment limits observed
- Single command capped at 60 minutes → full suite must be sharded.
- `php artisan test` with 133 file arguments silently fails on this host → batches of ~45.
- No Docker, Lighthouse or MCP client SDK installed.
