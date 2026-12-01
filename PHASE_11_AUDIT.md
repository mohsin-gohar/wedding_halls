# PHASE 11 — Admin, Analytics & Reporting

**Phase:** 11 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

---

## 1. Scope covered

Super Admin platform management, tenant suspension, platform configuration, real
dashboard metrics, booking/financial analytics, tenant-level isolation, exports, date
filters, audit logs, analytics permissions.

---

## 2. Files reviewed

| File | Status |
|---|---|
| `app/Support/PlatformMetrics.php` | REVIEWED (full) — **F17 verified** |
| `app/Livewire/AdminDashboard.php` (1300+ lines) | REVIEWED (metrics, suspend, audit) |
| `app/Livewire/Dashboard.php` (tenant analytics) | REVIEWED (date ranges, comparisons) |
| `app/Http/Middleware/EnsureSuperAdmin.php` | REVIEWED (full) |
| `app/Models/PageVisit.php` / `HallView.php` | REVIEWED |
| `routes/web.php` (admin group) | REVIEWED |
| `tests/Feature/AnalyticsIntegrityPhase11Test.php` | NEW |
| `tests/Feature/SuperAdminProvisionAndServicesCatalogTest.php` | REVIEWED + run |

---

## 3. Findings

### F17 — Fabricated analytics fallbacks — **VERIFIED (no defect found)**
- **Evidence:** `PlatformMetrics::snapshot()` derives every counter from real tables —
  `PageVisit::count()`, `HallView::count()`, `Booking::sum('grand_total')` filtered to
  `CONFIRMED`/`COMPLETED`, `User` role counts, `AuditLog::count()`, live `sessions`
  rows with a `PageVisit` fallback. No `rand()`/`mt_rand()`/hardcoded counters exist in
  `app/Livewire` or `app/Support` (grep: 0 real matches).
- **Regression added:** `AnalyticsIntegrityPhase11Test` asserts the page-visit delta
  equals exactly the inserted rows and that a `CANCELLED` booking does not move GMV.
- **Status:** closed.

### F16 — "Zero Commission" vs settlement — **FIXED (Phase 5)**
- Public copy corrected; commission remains a per-tenant business setting.

### P3-20 — No CSV/PDF export feature — **DOCUMENTED (gap)**
- **Evidence:** no `export` route or controller action exists in `routes/web.php`,
  `routes/api.php`, `app/Livewire`, or `app/Http/Controllers` (0 matches).
- **Impact:** the `reports.export` permission is defined in `PermissionMatrix` but no
  feature consumes it; users cannot download report files.
- **Action:** recorded as remaining work (needs a dedicated export component + tests);
  not implemented here to avoid shipping an untested feature.

### P3-21 — Unused report permissions — **DOCUMENTED**
- `reports.view`, `reports.financial`, `reports.export` are granted by the matrix but
  not enforced by any route/component (only a docblock reference in `Dashboard.php:550`).
- **Action:** keep until the export feature lands; documented so it is not mistaken for
  enforced authorization.

### Verified correct (no change)

| Control | Evidence |
|---|---|
| Super Admin gate | `EnsureSuperAdmin` → hard 403 (no redirect that confirms the area) |
| Tenant suspension | `suspendVendor()` sets verification+subscription SUSPENDED, audit-logged |
| Delete vs suspend | vendors with booking/payment/audit history are suspended, never deleted |
| Audit trail | 27 `AuditLog::` calls in `AdminDashboard` |
| Metrics caching | 1-minute snapshot keyed by a version counter; `flush()` on privileged writes |
| Date ranges | week / 90 days / year with previous-period comparison in `Dashboard.php` |
| Tenant isolation | every dashboard query scoped by `tenant_id` |

---

## 4. Phase 11 completion

| Criterion | Status |
|---|---|
| Platform management | VERIFIED |
| Tenant suspension | VERIFIED |
| Platform settings | VERIFIED (free-launch billing policy) |
| Real metrics (F17) | **VERIFIED + regression tests** |
| Booking/financial analytics | VERIFIED |
| Tenant-level isolation | VERIFIED |
| CSV/PDF exports | **GAP (P3-20)** |
| Date filters | VERIFIED |
| Audit logs | VERIFIED |
| Analytics permissions | VERIFIED (unused report perms documented) |
| Regression tests | DONE (5 tests) |

**Phase 11 status: COMPLETE WITH DOCUMENTED GAP** — F17 verified, 9 tests green, export gap recorded.