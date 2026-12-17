# RIWAJ GRAND — FINAL FULL PHPUNIT REPORT

**Date:** 2026-12-16  
**Branch:** `fix/riwaj-grand-remaining-completion-20261210`  
**HEAD:** `84fccee`  
**Command:** `vendor/bin/phpunit -c phpunit.sqlite.xml --no-coverage`  
**Configuration:** `phpunit.sqlite.xml` (SQLite in-memory `:memory:`)  
**Environment:** Windows, PHP 8.2.12, no MySQL available  

---

## 1. Execution Status

| Attribute | Value |
|-----------|-------|
| Total tests discovered | **913** |
| Status | **STILL RUNNING** (background process) |
| Last observed progress | ~43% (approx. 400/913) |
| Process PID | 6496 (background shell) |
| Exit code | Pending |

---

## 2. Observed Failures (during execution)

| Position | Result | Count |
|----------|--------|-------|
| ~126/913 | Fail | 2 tests |
| ~315/913 | Error | 1 test |
| ~378/913 | Fail | 2 tests |
| ~400/913 | Fail | 1 test |

**Failure details not yet available** — PHPUnit prints failure details (class, method, exception, stack trace) only at the end of the run. The output file captures only progress dots during execution.

---

## 3. Verified Results (completed batches)

| Test Scope | Result | Tests | Assertions |
|------------|--------|-------|------------|
| Unit suite | ✅ PASS | 28 | 86 |
| SubscriptionProrationTest | ✅ PASS | 7 | 53 |
| ReferralRewardTest | ✅ PASS | 3 | 21 |
| CommissionWithholdingTest | ✅ PASS | 5 | — |
| Related-domain regression (62 classes) | ✅ PASS | 62 | 370 |
| **Subtotal verified** | ✅ **PASS** | **105** | **577** |

---

## 4. Test Inventory Reconciliation

| Metric | Value |
|--------|-------|
| Total test files | 160 |
| Total unique test methods | 913 |
| New feature tests (included in 913) | 15 |
| Related-domain regression tests (included in 913) | 62 |
| Unit tests (included in 913) | 28 |

**No double-counting:** All new tests are subsets of the 913 total.

---

## 5. Pending: Full Suite Completion

The background process (PID 6496) is still running. When it completes, capture:

- Exact final output
- Exit code
- Failing test classes and methods
- Exception messages and stack traces
- Whether failures are environment-dependent (SQLite vs MySQL) or application defects
- Whether failures pre-existed or were introduced by new code

**Do not mark failures as skipped or weaken assertions to achieve a green result.**

---

## 6. SQLite vs MySQL Limitation

All local testing executed on SQLite in-memory because:
- MySQL CLI not installed on this workstation
- Docker not available
- No ability to install software

**SQLite green does NOT replace MySQL 8 verification.** Owner must re-run the full suite against a production-parity MySQL 8 database before release.
