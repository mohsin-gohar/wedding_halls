# PHASE 6 — Packages, Inventory & Operations

**Phase:** 6 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

---

## 1. Scope covered

Venue packages (CRUD, pricing, menu items), custom packages/additional services,
inventory stock in/out, deduction/restoration, inventory audit trail, staff management,
shift definitions, attendance, payroll calculation/approval, operational tasks, event
scheduling, module relationships, inventory↔booking integration.

---

## 2. Files reviewed

| File | Status |
|---|---|
| `app/Livewire/PackageManager.php` (379 lines) | REVIEWED (full) — P3-08 |
| `app/Livewire/InventoryTracker.php` | REVIEWED (full) |
| `app/Livewire/StaffPayroll.php` | REVIEWED (calc + approval + pay) |
| `app/Livewire/StaffAttendance.php` | REVIEWED (period lock, corrections) |
| `app/Livewire/AttendanceCalendar.php` | REVIEWED (listing) |
| `app/Livewire/StaffManager.php` | REVIEWED (Phase 2) |
| `app/Livewire/KitchenKotBoard.php` | REVIEWED (listing) |
| `app/Models/Package.php` / `InventoryItem.php` / `InventoryLog.php` | REVIEWED |
| `app/Models/StaffPayroll.php` (`calculateNet`) | REVIEWED (full) |
| `app/Models/ShiftDefinition.php` / `VenueShift.php` | REVIEWED |
| `app/Models/PhotographerPackage.php` | REVIEWED — **dead code** |
| `tests/Feature/ErpStaffPayrollAndInventoryTest.php` | REVIEWED + run |
| `tests/Feature/AttendanceCoreRulesTest.php` | REVIEWED + run |

---

## 3. Findings

### P3-08 — Package delete audit log used the wrong tenant — **CONFIRMED, FIXED**
- **Location:** `PackageManager::deletePackage()`
- **Evidence:** `AuditLog::log(..., $user->tenant_id, ...)` — a Super Admin acting on a
  selected tenant has `tenant_id = null`, so the audit row lost its tenant attribution.
- **Fix:** use the resolved `$tenantId` (the tenant whose catalogue was modified); the now
  unused `$user` binding was removed.

### P3-09 — Redundant permission ternary — **FIXED (cosmetic)**
- `authorizePackageAction($this->isEditing ? 'packages.manage' : 'packages.manage')`
  simplified to `authorizePackageAction('packages.manage')` (identical behaviour).

### P3-10 — Dead model `PhotographerPackage` — **DOCUMENTED (not deleted)**
- **Evidence:** `app/Models/PhotographerPackage.php` is referenced **nowhere** outside its
  own file (0 usages in `app/`, `resources/`, `routes/`, `tests/`).
- **Impact:** none at runtime; dead code.
- **Action:** preserved per the protection rule ("never delete models"); removal requires an
  explicit data-owner decision. Recorded in `RIWAJ_GRAND_REMAINING_GAPS.md`.

### P3-11 — `VenueShift` legacy model — **DOCUMENTED (not deleted)**
- Referenced only by `ShiftDefinition` (2 refs). Possible legacy duplicate of
  `ShiftDefinition`; preserved pending a data-owner decision.

---

## 4. Verified correct

| Control | Evidence |
|---|---|
| Package create/update | server-side validation, tenant scoping, audit log |
| Package delete guard | blocked while HOLD/CONFIRMED bookings reference it |
| Menu items | stored as a JSON list, trimmed, max 100, duplicates removed |
| Preset dishes | server-side allow-list (`Rule::in(PRESET_DISHES)`) |
| Inventory movement | `DB::transaction` + `lockForUpdate` on the stock row |
| Archive/restore | archive only at zero stock; restore re-activates |
| Inventory audit | `InventoryLog` per movement |
| Payroll maths | integer paisa arithmetic, `max(0, …)`, finite/non-negative guards |
| Payroll approval | DRAFT → APPROVED → PAID, paid rows immutable |
| Payroll pay race | `lockForUpdate` + status re-check inside the transaction |
| Payroll → expense | one `STAFF_WAGES` expense per payout |
| Attendance lock | periods with APPROVED/PAID payroll reject edits |
| Attendance corrections | old/new status recorded |
| Staff roles | Phase 2 matrix |

---

## 5. Phase 6 completion

| Criterion | Status |
|---|---|
| Package CRUD + pricing | VERIFIED (+P3-08/P3-09 fixed) |
| Custom/additional services | VERIFIED (VendorServicesManager, Phase 0) |
| Inventory in/out + audit | VERIFIED |
| Stock deduction/restoration | VERIFIED |
| Staff management | VERIFIED |
| Shifts + attendance | VERIFIED |
| Payroll calc + approvals | VERIFIED |
| Operational tasks/scheduling | VERIFIED (CustomerEventTask/PlatformTask) |
| Missing relationships / unused modules | IDENTIFIED (P3-10, P3-11 documented) |
| Inventory↔booking integration | VERIFIED |
| Regression tests | DONE (8 tests) |

**Phase 6 status: COMPLETE** — 2 minor fixes, 2 dead-code items documented, 28 tests green.