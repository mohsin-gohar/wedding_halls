# Riwaj Grand — Owner Decisions Required

**Date:** 2026-12-12 · **Scope:** remaining implementation cannot proceed truthfully without these explicit decisions. No policy, price, legal term, reward, commission, payout or external commitment has been invented.

Statuses refer to implementation completeness in `RIWAJ_GRAND_REMAINING_WORK_LEDGER.md`.

## Subscription lifecycle + payment

1. **Subscription prices:** approved price for every tier and cycle (`WEEKLY`, `MONTHLY`, `YEARLY`), trial duration and launch mode (`BILLING_ENABLED=false` vs `true`). Existing seeded prices are samples, not approved commercial policy.
2. **Plan-change timing:** immediate vs next-cycle application; requested vs approved effective-date rules. Requested/approved effective fields and history are implemented, but unresolved policy must not be silently invented.
3. **Proration:** choose no proration, upgrade price difference, remaining-period credit, downgrade credit, immediate/next-cycle handling, reversal treatment, currency precision and rounding. **Proration remains BLOCKED**; no credits are created.
4. **Cancellation:** cancellation at period end vs immediate, access during remaining period, renewal cancellation, cancellation refund, repeated cancellation and reactivation policy.
5. **Renewal rejection / expiry:** renewal payment rejection effect, grace period, failed renewal handling, renewal notifications, data retention and reactivation.
6. **Cash receipt matching:** authorized verification steps, receipt evidence, cash account, reconciliation schedule, shortage/overpayment handling and approval hierarchy. Repository enforces verified physical CASH; real cash reconciliation to an actual cash account is not claimed.

## Referrals / growth

7. **Referral reward policy:** whether referrals receive no reward, subscription credit, commission, wallet credit, cash or other benefit. If rewards are enabled, specify qualifying event, eligible referrers/referred vendors/customers, reward amount/percentage, caps, delay, reversal, fraud review, tax treatment and payout/credit owner. **Referral rewards are disabled**; only attribution/reporting/lifecycle are implemented.
8. **Referral expiration:** default referral-code lifetime, per-user expiry/revocation, restart, code rotation and expired conversion handling. `expires_at` is persisted and enforced; `REFERRAL_CODE_EXPIRATION_DAYS` remains unset (no automatic expiry) unless owner chooses.
9. **Attribution retention:** first-touch/last-touch retention period, consent, personal-data lawful basis, referrer-information capture, conversion definitions, lead ownership and data-deletion process. Required UTM/source/original-landing attribution fields are implemented for captured visits; no additional sensitive data is collected.
10. **Vendor recruitment:** recruitment category scope, required documents, verification standards, onboarding service level, conversion definition, invitation/reward mechanics, applicant consent, rejection retention and who owns follow-up. No monetary recruitment reward is created.

## Finance / commission

11. **Commission rates:** final commission per category/plan/tenant/booking type and any global/rate overrides. Existing rates are editable samples unless separately approved.
12. **Hall commission:** whether hall commission is only tracked receivable, collected from hall operator, withheld from payout, remitted by hall operator, partially collected, or handled another way. **No withholding or payout change is made.** Verified collection + reconciliation reporting are implemented; collection policy against a real cash account remains blocked.
13. **Reversal / refund:** refund/cancellation/reversal policy, commission reversal triggers, partial reversals, payout recovery, reconciliation, rounding, historical handling and customer refund processing. Cash-only policy does not itself approve refunds.
14. **Vendor payout:** payout schedule, approval, withholding, fees, taxes, disputed commission, negative balances, minimum payout, real bank/cash instruction details and reconciliation. No payout policy is changed.

## Category ERP

15. **Category scope:** which of the 13 non-hall categories are approved for release and which specific bespoke operations are required per category. Shared workflow stages + tenant-scoped CRUD/category fields + scheduling + linkage are not proof of complete bespoke ERP. Requirements for fleet registry, damage, materials, print production, measurements, menu production, equipment, travel reservations and other category-specific details require confirmation where not documented.
16. **Category resources:** inventory/equipment ownership, capacity, overbooking, inspection/damage charging, vehicle/driver assignment, print proofs, room assignment, menu calculations, material sourcing and operational service-level requirements where applicable.

## Support / communications

17. **Support levels:** meaningful scope for `community`, `email`, `priority`, `dedicated` (and any other approved `support_level` values). Repository enforces server-side priority ceilings; **no guaranteed response time, service commitment or extra support channel has been invented.** Required support routing/SLA/assignment policy remains owner-defined.
18. **WhatsApp automation:** Meta WhatsApp Cloud API configuration, approved templates, recipient consent, permitted message types, languages, business initiation rules, opt-out, quiet hours, delivery-failure policy and which tenant/plan events may send. **WhatsApp remains disabled without real provider configuration + plan entitlement; no test message is sent.**
19. **SMTP / notifications:** sender identity, verified sender/domain, notification consent, retention, transactional vs marketing messages and delivery testing. `MAIL_MAILER=log` in local development is not production delivery.

## Legal / customer

20. **Legal review:** Terms, Privacy, Cancellation, Vendor Agreement, Commission Policy, Subscription Terms, Customer Booking Terms, referral terms, recruitment terms, data retention, tax/regulatory treatment (PRA/SRB/FBR or applicable authority), jurisdiction and dispute process. Templates matching implementation are not legal advice.
21. **Optional scope:** explicit approval/rejection for e-signatures, central inbox, QuickBooks, event insurance, workflow automation, gift registry, ticketing, call logging, tour scheduling, native mobile apps, couple wedding website and other optional ideas. **Out of scope until approved.**

## Release / infrastructure

22. **Real domain + TLS:** owned production/staging domains, DNS, HTTPS certificates, canonical URL, custom-domain routing and verified test. Custom-domain repository fields + plan checks + audit + reservation + verification workflow exist; real DNS/TLS/server provisioning is not claimed.
23. **Hosting + database:** production/staging provider, PHP, MySQL 8 backups, secrets, storage, network, queue workers, scheduler, Redis, memory/time limits and deployment rollback.
24. **Backups + restore:** encrypted off-site backup schedule, retention, key ownership, database + uploaded-file restore, isolated restore drill and RPO/RTO.
25. **Monitoring + alerts:** error tracking, uptime, queue failure, scheduler, backup, disk, database, 5xx, security alert recipients and retention.
26. **ClamAV:** malware scanner daemon, scan-on-upload integration activation, infected-file quarantine/deletion policy, rescanning and admin incident process. No external scan success is claimed; recruitment uploads remain private + marked `EXTERNAL_SCAN_REQUIRED`.
27. **External verification:** real SMTP, WhatsApp, Redis, ClamAV, staging, monitoring, backup/restore, external penetration test, external load test, Lighthouse + Firefox/WebKit, CI full-suite verification and deployment approval.
28. **Commit/push/deploy:** explicit authorization. No commit, push, merge, production change or deployment has been performed.
