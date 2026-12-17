# Riwaj Grand — MySQL 8 Verification

**Date:** 2026-12-17
**Status: COMPLETE**
**Branch:** `fix/riwaj-grand-remaining-completion-20261210` · **HEAD:** `84fccee`

> This document supersedes the earlier `BLOCKED` version of this report. A safe,
> isolated MySQL 8 environment was provisioned locally, so migrations, foreign keys,
> decimal behaviour and the full PHPUnit suite have now actually been executed on
> MySQL 8. Nothing below is inferred from SQLite.

---

## 1. Test environment

| Property | Value |
|---|---|
| Server | **MySQL 8.4.9** (`C:\Program Files\MySQL\MySQL Server 8.4`) |
| Bind address / port | `127.0.0.1:3307` (not 3306 — avoids XAMPP entirely) |
| Data directory | `%TEMP%\opencode\mysql84-riwaj` — **isolated, throwaway** |
| Database | `riwaj_grand_test` |
| Application user | `riwaj` — `ALL PRIVILEGES ON riwaj_grand_test.*` and `riwaj_grand_dr_test.*` |
| XAMPP / Program Files data | **never read, written or migrated** |
| Config used | `phpunit.xml` with `DB_PORT` overridden by process environment |

Provisioning commands (for the owner, on a real host):

```text
mysqld --initialize-insecure --datadir=<fresh dir>
mysqld --datadir=<fresh dir> --port=3307
mysql -u root -e "CREATE DATABASE riwaj_grand_test CHARACTER SET utf8mb4;
                  CREATE USER 'riwaj'@'127.0.0.1' IDENTIFIED BY '<strong password>';
                  GRANT ALL PRIVILEGES ON riwaj_grand_test.* TO 'riwaj'@'127.0.0.1';
                  GRANT ALL PRIVILEGES ON riwaj_grand_dr_test.* TO 'riwaj'@'127.0.0.1';"
php artisan migrate --force
vendor/bin/phpunit --configuration phpunit.xml --no-coverage
```

The `riwaj_grand_dr_test` grant is required: without it the disaster-recovery drill
fails with `1044 Access denied ... to database 'riwaj_grand_dr_test'`. This was
observed and fixed during this cycle — see §4.

---

## 2. Migration and schema verification — COMPLETE

```text
php artisan migrate --force     → exit 0
```

| Check | Result |
|---|---|
| Migration files on disk | **94** |
| Migrations recorded as run | **94** |
| Base tables created | **94** |
| MySQL-only `RESTRICT` hardening migration | **applied** |

Foreign-key `DELETE_RULE` distribution across `riwaj_grand_test`:

| Rule | Count |
|---|---|
| `CASCADE` | 85 |
| `SET NULL` | 79 |
| **`RESTRICT`** | **16** |
| `NO ACTION` | 3 |
| **total constraints** | **183** |

The 16 `RESTRICT` constraints are the financial-ledger parent-deletion guards. They
exist only on MySQL — the SQLite test configuration documents 2 skips for them.

---

## 3. Full PHPUnit suite on MySQL 8 — COMPLETE

```text
vendor/bin/phpunit -c phpunit.xml --no-coverage
  --log-junit storage/logs/junit-full-suite-mysql-20261217.xml
```

| Metric | Result |
|---|---|
| **Tests** | **919** |
| **Assertions** | **7362** |
| **Failures** | **0** |
| **Errors** | **0** |
| **Skipped** | **0** |
| PHPUnit deprecations | 27 (non-failing notices from PHPUnit 11.5) |
| Wall time | 9144.65 s (2 h 32 m 24 s) |
| Runtime | PHP 8.2.12, PHPUnit 11.5.58, Laravel 12.77.0 |

Evidence: `storage/logs/junit-full-suite-mysql-20261217.xml` (326,855 bytes),
`storage/logs/full-suite-mysql-20261217.txt`.

**Skipped = 0 is the headline result.** The two MySQL-only `RESTRICT` assertions
executed and passed on MySQL rather than being skipped:

- `DatabaseIntegrityPhase3Test::test_financial_foreign_keys_are_enforced_as_restrict`
- `FinancialReportingIntegrityTest::test_financial_ledger_foreign_keys_restrict_parent_deletion`

JUnit confirms `skipped_count = 0` — no testcase carries a `<skipped/>` element.

### Re-verification of the headline claims on final code

The full suite above ran while the backup/DR work was still in progress. The delta was
re-run separately on final code:

```text
# Free-launch policy + RESTRICT FKs + financial reporting integrity
vendor/bin/phpunit -c phpunit.xml --no-coverage \
  tests/Feature/FreeLaunchNoCommissionPolicyTest.php \
  tests/Feature/DatabaseIntegrityPhase3Test.php \
  tests/Feature/FinancialReportingIntegrityTest.php
→ 15 tests, 74 assertions, OK, 0 skipped

# Backup / disaster recovery (final code incl. row-count manifest)
vendor/bin/phpunit -c phpunit.xml --no-coverage \
  tests/Feature/BackupAndDisasterRecoveryTest.php
→ 7 tests, 34 assertions, OK
```

---

## 4. Encrypted backup + disaster-recovery drill on MySQL 8 — COMPLETE

### 4.1 Encrypted backup

```text
php artisan backup:database --encrypt
→ Backup created successfully: backup_riwaj_grand_test_2026-12-17_15-11-32.sql.enc (126.07 KB)
  SHA256 : 8f8c21dbfbd5965f768b0fda0ba3ffb0690d8e0f8ae543c8d741767d2d2dcdf9
  payload : ENC:v2: + IV + HMAC-SHA256 + AES-256-CBC ciphertext
  sidecars: .sha256 checksum, .rows.json row-count manifest
```

### 4.2 Real restore drill

```text
php artisan backup:restore-test --force-dr-test-db
→ ✅ Step 1/5: Checksum integrity verified (SHA256 OK)
  ✅ Step 2/5: Backup payload authenticated & decrypted successfully
  ✅ Step 3/5: SQL payload validated (126.01 KB)
  ✅ Step 4/5: Isolated target database `riwaj_grand_dr_test`
  ✅ Step 5/5: Backup payload imported into `riwaj_grand_dr_test`
  Baseline: backup snapshot manifest backup_riwaj_grand_test_2026-12-17_15-11-32.sql.enc.rows.json

  | Isolated DB Target  | Status           | Checksum | Tables compared | Differences |
  | riwaj_grand_dr_test | RESTORE VERIFIED | VERIFIED | 94              | 0           |

  94 tables compared, 0 row-count mismatches, 0 missing tables, 0 unexpected tables.
  exit 0
```

This is a genuine restore: the payload is decrypted, imported into a separate schema,
and every table's row count is validated. Prior to this cycle the same command printed
`DR DRILL READY` without creating a database or importing a single statement.

### 4.3 Two defects found and fixed while proving this

| # | Defect | Fix |
|---|---|---|
| 1 | The drill had **no database privileges** to create/restore into `riwaj_grand_dr_test` — it now failed honestly with `1044 Access denied` instead of faking success | Scoped grant documented in §1; failure mode verified to be a loud `FAILURE`, not a silent pass |
| 2 | Row counts were compared against the **live** source database, so rows written after the dump (`audit_logs`, `cache`) made a *perfect* restore report `RESTORE MISMATCH` (observed: `audit_logs` 1 vs 0, `cache` 1 vs 0) | `backup:database` now writes a `.rows.json` snapshot manifest at dump time; the drill validates against that baseline and reports the baseline used |

Both are covered by `BackupAndDisasterRecoveryTest` (7 tests), including a **negative
test** that deliberately tampers with the snapshot manifest and asserts the drill then
returns `RESTORE MISMATCH` / exit 1 — so `RESTORE VERIFIED` cannot be vacuous.

---

## 5. What MySQL verification does and does not cover

| Covered — COMPLETE | Not covered |
|---|---|
| All 94 migrations incl. MySQL-only `RESTRICT` hardening | Production/staging MySQL (no deployment authorized) |
| 183 foreign-key constraints and their delete rules | Multi-server / replication failover |
| Decimal rounding and financial arithmetic on MySQL | Real production data volumes |
| Row locking / `lockForUpdate` paths exercised by the suite | Long-running concurrency stress beyond suite scope |
| Encrypted backup, checksum, restore and row-count validation | Off-host backup storage retention |
| 919 tests, 7362 assertions, **0 skipped** | Real ClamAV / SMTP / WhatsApp providers (external) |

---

## Verdict

**MYSQL 8 VERIFICATION: COMPLETE.**

Migrations, schema, foreign keys (including all 16 `RESTRICT` financial guards), the
full 919-test suite with **zero skips**, encrypted backup and a real restore drill with
row-count validation have all been executed against MySQL 8.4.9 in an isolated
environment. No result in this report is inferred from SQLite, and no MySQL result was
fabricated.
