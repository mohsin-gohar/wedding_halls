# PHASE B — BATCH 17 REPORT

- **Batch number:** 17
- **Categories:** 9 (`database/seeders`), 10 (`database/factories`), 11 (`routes`), 12 (`bootstrap`)
- **Date:** 2026-12-01
- **Baseline HEAD:** `80a0f6b` (clean tree)
- **Files in batch:** 12

## Files reviewed (exact paths, actual line counts read in full)

| # | Path | Lines read | Status |
|---|------|-----------|--------|
| 1 | database/seeders/DatabaseSeeder.php | 1–758 (758) | FULLY READ |
| 2 | database/seeders/VendorCategorySeeder.php | 1–242 (242) | FULLY READ |
| 3 | database/seeders/DemoVenuesSeeder.php | 1–353 (353) | FULLY READ (was PARTIAL) |
| 4 | database/seeders/AnalyticsDataSeeder.php | 1–191 (191) | FULLY READ (was PARTIAL) |
| 5 | database/seeders/PermissionMatrixSeeder.php | 1–61 (61) | FULLY READ |
| 6 | database/seeders/VendorEcosystemSeeder.php | 1–231 (231) | FULLY READ |
| 7 | database/factories/UserFactory.php | 1–46 (46) | FULLY READ |
| 8 | routes/api.php | 1–87 (87) | FULLY READ |
| 9 | routes/console.php | 1–14 (14) | FULLY READ |
| 10 | routes/web.php | 1–661 (661) | FULLY READ |
| 11 | bootstrap/app.php | 1–84 (84) | FULLY READ |
| 12 | bootstrap/providers.php | 1–7 (7) | FULLY READ |

- **Files fully reviewed:** 12
- **Files partially reviewed:** 0
- **Access-blocked files:** 0
- **Matrix note:** The initial (now-cleared) CSV snapshot contained phantom seeder/factory paths (e.g. `DemoSeeder.php`, `SuperAdminSeeder.php`, `TenantFactory.php`) that do not exist. The live CSV has 595 rows and none of those phantom paths; all real seeder/factory files are now FULLY READ. No phantom rows remain.

## New findings and severity

### PB-B17-001 — P3 (Observation) — Demo vendor named "Jashan Events Co."
- **File/line:** `database/seeders/VendorEcosystemSeeder.php:112`
- **Behavior:** Demo vendor `Jashan Events Co.` / `jashanevents.pk` — "Jashan" is a common Urdu word for a wedding celebration, but it echoes the old "Jashn Planner" product name.
- **Impact:** Demo data only; production-guarded. Minor brand-adjacent naming.
- **Required remediation:** Optional rename to avoid confusion with legacy branding. Design decision.

### PB-B17-002 — P3 (Observation) — routes/web.php is large (661 lines) but well-structured
- **File/line:** `routes/web.php:1-661`
- **Behavior:** Route ordering is deliberate (availability before `{id}`, vendor ERP before `/vendor/{slug}` catch-all, public profile after ERP). Auth/tenant/permission middleware applied consistently. `/ready` health probe checks DB, cache, lock store, and private filesystem.
- **Impact:** None; positive.
- **Required remediation:** None.

## Confirmed defects
- None (no P0/P1/P2 confirmed defects). Seeders are production-guarded and idempotent (`firstOrCreate`/`updateOrCreate`). `PermissionMatrixSeeder` syncs roles without deleting user assignments. Routes enforce auth, tenant scoping, and permission gates; login is rate-limited and POST-only logout prevents CSRF.

## Dependencies requiring follow-up
- None.

## Updated review coverage
- **Batch 17:** 12 files newly FULLY READ (2 were PARTIAL).
- **Cumulative FULLY READ:** 283 + 12 = **295**.
- **Remaining INVENTORY ONLY:** 298 − 10 = **288** (10 INVENTORY ONLY in this batch; 2 were PARTIAL).
- **Remaining PARTIAL:** 14 − 2 = **12**.
- **Eligible-file full-read coverage:** 295 / 595 ≈ **49.6%**.
- **All `database/seeders`, `database/factories`, `routes`, `bootstrap` INVENTORY ONLY/PARTIAL files are now FULLY READ.**

## Next unread path (checkpoint)
- **Next batch (18):** `config` INVENTORY ONLY (~30 files) — read each config file completely.