# Riwaj Grand â€” Remaining Defects

**Date:** 2026-12-17
**Branch:** `fix/riwaj-grand-remaining-completion-20261210`
**HEAD:** `84fccee` (all work in this document is uncommitted, as required)

Every item below was re-verified against the working tree on 2026-12-17. Items are
ordered by severity. Statuses use the required vocabulary only.

---

## 1. PARTIAL (reduced) — category-specific vendor ERP depth

**What was added in this cycle (verified):**

- Real persisted operational records: service_booking_operation_records table + App\Models\ServiceBookingOperationRecord + CategoryWorkflowService::addRecord/updateRecord() + Livewire UI in VendorCategoryOperations.
- Per-category record types now defined in App\Support\CategoryWorkflows::recordTypes() for all 13 non-hall categories.
- The 6 previously-named gaps now have real record types/fields:
  - 	ransport: ehicle_dispatch (vehicle/driver/route/departure/return/odometer) + maintenance
  - equipment-rentals: ental_issuance (issue/return/condition/qty) + damage_inspection
  - 	ravel-hospitality: oom_reservation (room/guest/check-in/out/confirmation) + guest_transfer
  - invitations-printing: print_proof + production_run (quantity/paper/finish/printed/delivered)
  - clothing-fashion: measurement + itting (garment/measurements/fit/alteration/delivery)
  - entertainment: ehearsal (session type/sound check) + performance_log
- Tests: 	ests/Feature/CategoryOperationRecordsTest.php — **4 tests, 62 assertions, PASS** (SQLite).

**What remains (still needs owner business spec / deeper productization):**

- No dedicated fleet vehicle master, driver roster, route planner, or maintenance scheduler module beyond per-booking records.
- No dedicated room inventory/property master beyond per-booking reservation records.
- No file-upload proof artifact workflow (records store proof status/version metadata).
- No measurement template builder / garment catalog beyond per-booking measurement/fitting records.

These are product-depth gaps, not missing records. They require owner confirmation of the exact business process before building deeper masters.
---|---|---|
| `App\Models\DigitalContract` | `digital_contracts` | NOT VERIFIED â€” no route, controller, view, seeder or test references it |
| `App\Models\DispatchLog` | `dispatch_logs` | NOT VERIFIED â€” no route, controller, view, seeder or test references it |

Both have migrations and both tables exist, but nothing in `app/`, `routes/`,
`resources/` or `tests/` reads or writes them. `App\Services\DispatchService` writes its
dispatch history to the log channel instead.

These are dead schema, not behavioural defects: they cannot corrupt data or leak access.
They are recorded here rather than dropped, because deleting already-shipped migrations
carries more risk than leaving two unused tables.

**To close it:** either wire the two features up, or schedule a follow-up migration that
drops the unused tables once the owner confirms nothing external reads them.

---

## 3. BLOCKED â€” daemon- and infrastructure-dependent controls

| Item | Status | Blocking resource |
|---|---|---|
| Real ClamAV daemon scan (EICAR through `clamd`) | BLOCKED | No `clamd` on this workstation. Fail-closed `ClamAvClean` rule, EICAR detection and quarantine are verified by automated tests instead. |
| Real SMTP delivery + credential handling | BLOCKED | No SMTP credentials available (never requested or entered anywhere) |
| WhatsApp Cloud API outbound delivery | BLOCKED | `WHATSAPP_*` credentials blank by design; dispatch stays in log/sandbox mode |
| External penetration test | NOT VERIFIED | No external engagement available |
| WAF / DDoS perimeter | NOT STARTED | Requires owner VPS/DNS access |
| Staging + production deployment | BLOCKED | Requires owner infrastructure and authorization; no deploy was performed |

---

## 4. OUT OF SCOPE â€” deliberately not changed

| Item | Reason |
|---|---|
| Paid financial features (Stripe/PayPal/JazzCash/EasyPaisa, commissions, rewards, withholding, proration) | Permanently off under the free-launch policy. No gateway SDK, route, webhook, job or scheduled command exists. |
| Production DNS / production database / deployment | No authorization granted |
| Commits, pushes, merges | Not authorized in this cycle; all work remains uncommitted |
| Clerk authentication | Targets JS/mobile frameworks, not this Laravel app. Not integrated. |

---

## 5. COMPLETE â€” defects found and fixed during this cycle

These were real defects present in the tree at the start of this cycle. All are now fixed
and covered by regression tests.

| # | Defect | Impact | Fix | Evidence |
|---|---|---|---|---|
| 1 | `backup:restore-test` printed `DR DRILL READY` / "Completed Successfully" **without creating the target database or importing a single statement** â€” the row-count table was hard-coded to zeros | Disaster-recovery control gave false assurance that a restore had been proven | Real restore: creates the isolated DB, imports the payload, compares per-table row counts, returns FAILURE on any mismatch; `--force-dr-test-db` now enforced; non-MySQL drivers fail loudly instead of pretending | `BackupAndDisasterRecoveryTest` (5 tests, 21 assertions, passing on SQLite and MySQL) |
| 2 | `BackupDatabaseCommand::generateSqlFallback()` wrote a three-line header comment and returned `true` | A host without `mysqldump` produced "backups" containing **no schema and no data**, reported as success | Built-in PDO exporter dumps schema + rows for MySQL and SQLite (binary-safe hex literals), throws on any failure | `storage/app/backups/backup_riwaj_grand_test_2026-12-15_15-49-56.sql` is 103 bytes and contains only comments â€” pre-fix artefact kept as proof; new dumps are 143â€“163 KB |
| 3 | SQLite branch of `backup:database` wrote a header-only placeholder for `:memory:` / missing-file databases and reported success | Same silent-empty-backup risk on SQLite | Routes `:memory:` databases through the real SQL exporter; file-backed SQLite still copied byte-for-byte | `test_backup_and_restore_round_trip_preserves_row_counts_on_the_active_driver` |
| 4 | The new exporter still reported success when the source schema yielded **zero tables** (found by running the new test on MySQL) | Header-only file reported as a successful backup â€” defect #2 surviving in a new form | Exporter now resolves the schema from `DATABASE()` (the schema the connection is actually attached to) instead of trusting a caller-supplied name, and **throws** when zero tables are dumped so the command reports FAILURE | Found on MySQL 8.4.9; fixed and re-verified on both drivers |
| 5 | `App\Services\DispatchService` sent customer-facing messages branded "Jashn Planner" / `jashnplanner.com` | Wrong brand in outbound WhatsApp/SMS copy | Rebranded to Riwaj Grand; the SMS signature now uses `config('app.url')` instead of a hardcoded foreign domain | `app/Services/DispatchService.php` |
| 6 | `.env.production` did not state the withholding/proration free-launch flags explicitly | Config defaults are `false`, so behaviour was correct, but a future default change could silently flip production | Explicit `COMMISSION_WITHHOLDING_*` and `SUBSCRIPTION_PRORATION_ENABLED=false` added to the FREE-LAUNCH POLICY block, matching `.env.production.example` | `.env.production` FREE-LAUNCH POLICY block |

A stale "Jashn Planner" reference in `database/migrations/2026_11_20_000001_create_subscription_plans.php`
(a comment only) was also corrected.

---

## Verdict

**REMAINING DEFECTS: PARTIAL.**

No defect remains that affects data integrity, access control, financial policy or test
correctness. The open items are (a) category-specific ERP depth that requires a business
specification, (b) two unused model/table pairs, and (c) controls blocked on owner
infrastructure and external credentials.
