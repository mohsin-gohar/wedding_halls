# RIWAJ GRAND — REMAINING GAPS

**Updated:** 2026-11-30 · Branch `audit/riwaj-grand-repair-20261126`
**Open P0/P1: 0** · Release: NOT APPROVED (staging/UAT only)

---

## 1. Production infrastructure (blocking)

| ID | Gap | Impact |
|---|---|---|
| P3-24 | ClamAV not integrated (0 references) | Uploads not virus-scanned |
| — | No backup automation + restore drill on real host | Data loss risk |
| — | No error monitoring (Sentry/Uptime-Kuma channel) | Silent failures |
| — | Real SMTP not configured (`MAIL_MAILER=log`) | No email delivery |
| — | Redis not provisioned (database drivers used) | Scale ceiling |
| — | No external pentest / load test | Unknown risk |
| P3-25 | `php-fpm` runs as root in supervisor.conf | Hardening |

## 2. Missing features vs benchmark

| Gap | Benchmark |
|---|---|
| E-signatures on contracts | PlanningPod |
| Central email inbox | PlanningPod |
| QuickBooks/accounting export | PlanningPod |
| Event insurance | PlanningPod |
| Workflow automation/triggers | PlanningPod |
| Couple wedding website + gift registry | WedMeGood/WeddingWire |
| Event ticketing/check-in | PlanningPod |
| Mobile apps (iOS/Android) | WedMeGood/WeddingWire |
| CSV/PDF report exports (`reports.export` unused) | PlanningPod |
| Call logging / tour scheduling | PlanningPod |

## 3. Test / environment

| Gap | Note |
|---|---|
| Full 484-test single-process run | Deadlocks on local MariaDB 10.4 (~52%); CI MySQL 8 authoritative |
| 2 pre-existing skips | payroll / salary-slip guards |
| 1920px, Firefox, WebKit, Lighthouse | Not run |
| No Redis/SMTP/queue workers locally | Not exercised |

## 4. Dead code / cleanup (documented, not deleted)

| Item | Note |
|---|---|
| `PhotographerPackage` model | 0 references (protected from deletion) |
| `VenueShift` model | Only `ShiftDefinition` refs |
| `public/favicon.ico` | 0 bytes, unreferenced |
| `eventhub-logo.*` | Unreferenced after F30 |
| Nested `wedding_halls/` | Gitignored duplicate copy (local only) |

## 5. Recommended next steps

1. Provision backups + run a restore drill.
2. Wire Sentry + Uptime-Kuma.
3. Configure real SMTP and Redis.
4. Add ClamAV scanning.
5. Implement e-signatures and the email inbox.
6. Add CSV/PDF exports.
7. Run an external pentest and load test.
8. Verify the full suite on MySQL 8 (CI).