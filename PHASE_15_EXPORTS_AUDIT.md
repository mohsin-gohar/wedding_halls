# PHASE 15 — Exports Audit (CSV + PDF)

**Date:** 2026-12-01 · **Branch:** `audit/riwaj-grand-repair-20261126`
**Scope:** verify and complete the CSV export feature, then add PDF exports using the existing `barryvdh/laravel-dompdf` dependency (no new paid service).

---

## 1. Files reviewed

| File | Status |
|---|---|
| `app/Http/Controllers/ReportExportController.php` | REVIEWED (full) |
| `routes/web.php` (export routes) | REVIEWED |
| `tests/Feature/ReportExportTest.php` | REVIEWED (full) |
| `resources/views/documents/payments-export.blade.php` | REVIEWED (new) |
| `resources/views/documents/bookings-export.blade.php` | REVIEWED (new) |
| `app/Support/PermissionMatrix.php` | REVIEWED (reports.export) |

---

## 2. Authorization

| Check | Result |
|---|---|
| Unauthenticated | `abort_unless($user, 403)` |
| Permission | `PermissionMatrix::userCan($user, 'reports.export')` enforced **in the controller** |
| Super Admin / platform finance | cross-tenant read allowed (oversight) |
| Everyone else | `where('tenant_id', $user->tenant_id)` |
| Tenant id from request | **never** read — no IDOR by parameter tampering |

**Defect found & fixed:** `ROLE_TENANT_OWNER` and `ROLE_MANAGER` were missing
`reports.export` (only `ROLE_ACCOUNTANT` / platform roles had it), so legitimate owners
received 403. Added to both blocks; all 5 role blocks now grant it.

---

## 3. CSV correctness

| Item | Implementation |
|---|---|
| Content type | `text/csv; charset=UTF-8` |
| Filename | `riwaj-grand-{payments\|bookings}-Ymd-His.csv` |
| Delimiter | default comma via `fputcsv` |
| Streaming | `streamDownload` + `chunk(500)` (constant memory) |
| Empty result | header row only |
| Formula injection | cells starting with `= + - @ \t \r \n` prefixed with `'` |
| Date filters | optional `from` / `to` (`Y-m-d`), validated, `from <= to` |
| Invalid filter | `422` |

---

## 4. PDF correctness

| Item | Implementation |
|---|---|
| Engine | `barryvdh/laravel-dompdf` (already installed) |
| Views | `documents/payments-export`, `documents/bookings-export` |
| Escaping | Blade `{{ }}` auto-escaping |
| Paper | A4 landscape |
| Limit | 5,000 rows per export |
| Empty result | explicit "No … match" message |
| Response | `download()` with `application/pdf` |

---

## 5. Remaining issues

- Very large exports (>5,000 rows) are capped for PDF; CSV streams without a cap.
- No background/queued export (synchronous download).
- No XLSX (CSV only).