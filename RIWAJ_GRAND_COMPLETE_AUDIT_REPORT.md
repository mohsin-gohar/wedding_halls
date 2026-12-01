# RIWAJ GRAND — COMPLETE REPOSITORY AUDIT REPORT

**Repository:** `mohsin-gohar/wedding_halls`
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`
**`main`:** `07bc5fe397fbb0fd7de05678d68830fc027a8872` (untouched)
**Date:** 2026-11-30
**Deployment:** none. Production data untouched.

---

## 1. Inventory

| Metric | Value |
|---|---|
| Tracked files | 559 |
| Project PHP files | 479 |
| Models / Livewire / Services / Controllers | 63 / 61 / 10 / 8 |
| Migrations / Seeders | 76 / 6 |
| Routes | 121 |
| Tests (Unit / Feature / Browser) | 21 / 685 / 8 |
| Review matrix rows | 148 |

## 2. Method

- Phase 0 baseline (local tag `audit/baseline-cfd6045`), no history rewrite.
- Line-by-line review of models, controllers, services, middleware, policies, routes,
  config, migrations, seeders, Livewire components, Blade views, tests, deploy files.
- Static gates: `php -l`, Pint, `route:list`, `view:cache`, `config:cache`, `npm run build`.
- Runtime: MySQL (MariaDB 10.4 local), PHPUnit in batches, Playwright/Chromium.
- Every fix regression-tested; nothing skipped or suppressed.

## 3. Confirmed defects fixed (by phase)

| Phase | Defect |
|---|---|
| 1 | F10 2FA re-enrolment without password; F11 session flag not user-bound; F12 recovery replay; F13 RSVP data leak; F14 demo admin credentials |
| 2 | F2 enterprise role permission drift; F8 booking-manager helper; P2-04 in-memory status drift |
| 3 | F1 utility backfill date crash; F7 reference collision; F20 FK silent skip; F22 analytics seeder prod guard |
| 4 | F25 per-process booking lock (fail-closed) |
| 5 | P1-04 monthly/weekly summaries always 0; F16 false "Zero Commission" |
| 6 | P3-08/09 package audit tenant + redundant guard |
| 7 | F26 fabricated NTN/phone/venue on 4 documents |
| 8 | F23 SMS opt-in + explicit consent + UI |
| 9 | F27/F28 listener accumulation |
| 10 | F30 stale EventHub SW cache; cache invalidation; lazy-load; JSON-LD |
| 11 | F17 verified (real metrics) + tests; export gap documented |
| 12 | **P1-06 email verification never persisted**; P2-07 mojibake; P1-01 unit DB access |
| 13 | **P1-07 deploy.sh swallowed symlink failure**; **P1-08 hostinger:setup false success** |

## 4. Test results (final)

```
Unit                      OK (21 tests, 66 assertions)
Feature (batched)         OK (685 tests; 2 pre-existing skips)
Security/isolation/finance OK (66 tests, 242 assertions)
Browser responsive        OK (7 viewports × 7 routes)
Browser website E2E       OK (7 tests)
Pint / lint / build       PASS
git diff --check          clean
```

## 5. Release decision

**NOT APPROVED for production.** Locally release-ready for staging/UAT. Blockers are
infrastructure (backups, monitoring, SMTP/Redis, ClamAV, pen/load test) and the missing
features listed in `RIWAJ_GRAND_REMAINING_GAPS.md`.