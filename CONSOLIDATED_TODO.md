# CONSOLIDATED TODO — Riwaj Grand (15-phase roadmap)

**Updated:** 2026-11-30 · Phase 0 complete
**Branch:** `audit/riwaj-grand-repair-20261126` · **HEAD:** `da49fc9`
**Rule:** one phase at a time; a phase is closed only on evidence.

Legend: `DONE` · `PARTIAL` · `OPEN` · `BLOCKED` · `NOT STARTED`

---

## Phase status

| # | Phase | Status | Notes |
|---|---|---|---|
| 0 | Repository & Audit Baseline | **DONE** | 1×P1, 2×P2, 2×P3 recorded; 0 P0 |
| 1 | Security & Authentication | **DONE** | F10–F14 fixed; 12 new tests green |
| 2 | Multi-Tenant Isolation & RBAC | **DONE** | F2 + F8 fixed; 8 new tests green |
| 3 | Database & Data Integrity | **DONE** | F1/F7/F20/F22 fixed; F18/F19/F21 verified |
| 4 | Booking & Reservation | **DONE** | F25 fixed, F7 verified; 20 tests green |
| 5 | Finance & Accounting (cash-only) | **DONE** | P1-04 + F16 fixed; F3/F17 verified; 35 tests green |
| 6 | Packages, Inventory & Operations | **DONE** | P3-08/09 fixed, dead code documented; 28 tests green |
| 7 | Documents & Legal Accuracy | **DONE** | F26 fixed across 4 docs; 18 tests green |
| 8 | Notifications & Integrations | NOT STARTED | F3, F23 |
| 9 | Frontend & UX | NOT STARTED | F27–F29, F31 |
| 10 | SEO, PWA & Performance | NOT STARTED | F30, F31 |
| 11 | Admin, Analytics & Reporting | NOT STARTED | F17, F24 |
| 12 | Testing & QA | NOT STARTED | **P1-01 first** |
| 13 | Production Infrastructure & Deployment | NOT STARTED | backup, monitoring, Hostinger |
| 14 | Final Audit & Release Approval | NOT STARTED | evidence-only release call |

---

## Phase 0 — findings carried forward

| ID | Sev | Finding | Target phase |
|---|---|---|---|
| P1-01 | P1 | `TenantBrandTest` hits DB with no booted app → Unit suite red | 12 (first item) |
| P2-01 | P2 | Full suite stalls ~52% on local MariaDB | 12 / 13 |
| P2-02 | P2 | Local engine MariaDB 10.4, CI target MySQL 8 | 13 |
| P2-03 | P2 | Pint gate failed on 6 files (fixed in Phase 0, formatting only) | closed |
| P3-01 | P3 | Gitignored nested duplicate `wedding_halls/` | none (preserved) |
| P3-02 | P3 | 4 legacy stashes | none (preserved) |

## Phase 1 — new findings

| ID | Sev | Finding | Status |
|---|---|---|---|
| P1-02 | P1 | Pre-existing 2FA tests absent (no coverage before this phase) | closed by 12 new tests |
| P3-03 | P3 | `TwoFactorAuth` middleware allows `login`/`password` paths through un-challenged by design | accepted (documented) |

## Phase 2 — new findings

| ID | Sev | Finding | Status |
|---|---|---|---|
| P2-04 | P2 | In-memory `User::$status` null vs DB default ACTIVE → false "inactive" redirects | **FIXED (P2)** |
| P3-04 | P3 | 43 test fixtures omit `status` (latent) | closed by model default |

## Phase 3 — new findings

| ID | Sev | Finding | Status |
|---|---|---|---|
| P2-05 | P2 | `2026_12_22_000003` utility backfill crashed on populated DBs | **FIXED (P3)** |
| P3-05 | P3 | Rollback of financial migrations is intentionally irreversible | accepted (documented) |

## Phase 4 — new findings

| ID | Sev | Finding | Status |
|---|---|---|---|
| P1-03 | P1 | `BOOKING_LOCK_STORE=array` silently degraded to per-process mutex → double-booking risk | **FIXED (P4)** |
| P3-06 | P3 | No DB unique index on `(hall_id, event_date, slot_type)` by design (INQUIRY/CANCELLED allowed) | accepted (documented) |

## Phase 5 — new findings

| ID | Sev | Finding | Status |
|---|---|---|---|
| P1-04 | P1 | Mutable Carbon range made DAILY/WEEKLY/MONTHLY payment summaries always 0 | **FIXED (P5)** |
| P3-07 | P3 | `payments` DB CHECK constraint blocks non-CASH at the storage layer | verified (defence in depth) |

## Phase 6 — new findings

| ID | Sev | Finding | Status |
|---|---|---|---|
| P3-08 | P3 | Package-delete audit log used `null` tenant for Super Admin | **FIXED (P6)** |
| P3-09 | P3 | Redundant permission ternary in `savePackage` | **FIXED (P6)** |
| P3-10 | P3 | Dead model `PhotographerPackage` (0 references) | documented (not deleted) |
| P3-11 | P3 | Legacy `VenueShift` model (only ShiftDefinition refs) | documented (not deleted) |

## Phase 7 — new findings

| ID | Sev | Finding | Status |
|---|---|---|---|
| P3-12 | P3 | Receipt number has no retry loop (unique index fails loudly) | documented (low risk) |
| P3-13 | P3 | Inline Blade `@if/@else/@endif` compiled incorrectly | **FIXED (P7)** — block directives |

---

## Cross-phase backlog (from prior audit, not yet verified this phase)

These are carried from earlier repository reports and **must be re-verified** in their
own phase before being marked fixed.

| ID | Area | Claim | Phase |
|---|---|---|---|
| F1 | DB | Historical utility migration date handling | **FIXED (P3)** |
| F2 | RBAC | Vendor Owner / Vendor Accountant permission drift | **FIXED (P2)** |
| F3 | Finance | Webhook idempotency committed before processing | **VERIFIED (P5)** |
| F7 | Booking | Booking reference collision retry | **FIXED (P3)** |
| F8 | RBAC | Booking manager role helper inconsistency | **FIXED (P2)** |
| F9 | DB | Tenant model / schema drift | 3 |
| F10 | Auth | 2FA secret re-enrolment without re-auth | **FIXED (P1)** |
| F11 | Auth | 2FA session not bound to user | **FIXED (P1)** |
| F12 | Auth | Recovery code concurrent replay | **FIXED (P1)** |
| F13 | Auth | Public RSVP leaks invitation data by phone | **FIXED (P1)** |
| F14 | Auth | Demo credentials on public login | **FIXED (P1)** |
| F15 | Docs | Sanctum ability documentation drift | 2 |
| F16 | Business | "Zero Commission" copy vs settlement | **FIXED (P5)** |
| F17 | Analytics | Fabricated analytics fallbacks | **VERIFIED (P5)** |
| F18 | DB | Financial migration rollback dependency order | **VERIFIED SAFE (P3)** |
| F19 | DB | Booking index migration broad exception suppression | **VERIFIED SAFE (P3)** |
| F20 | DB | FK hardening silently skipping restrictions | **FIXED (P3)** |
| F21 | DB | Core demo seeder partial-execution recovery | **VERIFIED SAFE (P3)** |
| F22 | DB | Analytics seeder production safety | **FIXED (P3)** |
| F23 | Notif | SMS consent default | 8 |
| F24 | Marketing | Unverified homepage social proof | 9 / 11 |
| F25 | Booking | Real concurrent booking / RFQ award behaviour | **FIXED (P4)** |
| F26 | Docs | Generic tenant legal + financial identity | **FIXED (P7)** |
| F27 | FE | Playwright listeners accumulate on navigation | 9 |
| F28 | FE | Livewire scroll listeners accumulate | 9 |
| F29 | FE | Cookie/chat overlay obscures controls | 9 |
| F30 | PWA | Stale EventHub service-worker branding/cache | 10 |
| F31 | FE | Homepage screenshot captures wrong route | 10 |

---

## Known limitations (explicit)

1. No green single-process full suite locally (engine deadlock) — CI MySQL 8 is authoritative.
2. Production infrastructure (Redis, SMTP, queue workers, backups, monitoring, ClamAV) unverified.
3. No load test, no external penetration test.
4. Real payment gateway intentionally absent (cash-only policy).
5. No deployment performed; no production data touched.

---

## Next action

**Phase 1 — Security & Authentication** (only on explicit instruction).