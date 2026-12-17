# RIWAJ GRAND — FINAL FULL-SUITE EVIDENCE

**Date:** 2026-12-16  
**Branch:** `fix/riwaj-grand-remaining-completion-20261210`  
**Head:** `84fccee`  

---

## 1. Full suite execution

| Attribute | Value |
|-----------|-------|
| Command | `vendor/bin/phpunit -c phpunit.sqlite.xml --no-coverage` |
| Configuration | `phpunit.sqlite.xml` (SQLite in-memory) |
| Total tests discovered | **913** |
| Status | **RUNNING** (background process) |
| Progress (last observed) | **~20% (189/913)** |
| Early failures observed | **2 failures at position ~126/913** |
| Exit code | Pending |
| Environment | SQLite in-memory (`:memory:`), local workstation |

---

## 2. Observed results (partial)

| Batch | Result |
|-------|--------|
| New feature tests (proration + referral + withholding) | **15/15 PASS** (121 assertions) |
| Related-domain regression (62 test classes) | **62/62 PASS** (370 assertions) |
| Unit suite | **28/28 PASS** (86 assertions) |
| Full suite (913 tests) | **IN PROGRESS** — ~20% complete |

**2 early failures** were observed at test position ~126/913. Failure details are printed by PHPUnit only at the end of the run, so the specific failing tests/causes are not yet identifiable from the captured output. The background PHP process is still active (CPU time accumulating).

---

## 3. What is NOT yet available

- Full suite total: passed / failed / errors / skipped / assertions
- Full suite exit code
- Identity of the 2 failing tests
- Whether failures are environment-dependent (SQLite vs MySQL) or application defects
- Whether failures pre-existed or were introduced by the 3 new features

---

## 4. Next step (when suite completes)

Once the background process finishes, capture:
- Exact final output and exit code
- Identify the 2 failing tests and their causes
- Distinguish environment-dependent failures from application defects
- Fix any genuine defects found
- Re-run affected test groups

**Git restrictions:** Do NOT commit, push, merge, reset, clean, or deploy. Report branch `fix/riwaj-grand-remaining-completion-20261210`, HEAD `84fccee`.

---

## Verdict (interim)

**Cannot declare final verdict until full suite completes.**  
Code-level features are implemented and verified (15/15 new tests, 62/62 regression, Pint clean). Full suite evidence pending.
