# RIWAJ GRAND — COMMISSION WITHHOLDING AUDIT

**Date:** 2026-12-16  
**Branch:** `fix/riwaj-grand-remaining-completion-20261210`  
**Head:** `84fccee`  
**Policy status:** DISABLED BY DEFAULT (opt-in)

---

## 1. Configuration

| Key | Default | Env var | Source |
|-----|---------|---------|--------|
| `platform.commission.withholding_enabled` | `false` | `COMMISSION_WITHHOLDING_ENABLED` | `config/platform.php` |
| `platform.commission.withholding_rate_percent` | `0` | `COMMISSION_WITHHOLDING_RATE_PERCENT` | `config/platform.php` |
| `platform.commission.withholding_cap_amount` | `0` | `COMMISSION_WITHHOLDING_CAP_AMOUNT` | `config/platform.php` |
| `platform.commission.minimum_payout_threshold` | `0` | `COMMISSION_WITHHOLDING_MIN_PAYOUT_THRESHOLD` | `config/platform.php` |
| `platform.commission.hold_period_days` | `0` | `COMMISSION_WITHHOLDING_HOLD_DAYS` | `config/platform.php` |

**OFF-by-default verification:**
- `config/platform.php`: `'withholding_enabled' => env('COMMISSION_WITHHOLDING_ENABLED', false)` — master kill switch.
- `.env.example`: added all keys with `false`/`0` defaults.
- `.env.production.example`: added all keys with `false`/`0` defaults.
- Rate clamped to 0..100%; basis-point integer math (`intdiv($amountMinor * $rateBps, 10000)`).
- **When disabled:** `withholdForPayout()` and `releaseForPayout()` return `0.0` immediately; no reads/writes; full payout amount paid exactly as before.

---

## 2. Service & model implementation

| Component | Path | Purpose |
|-----------|------|---------|
| Service | `app/Services/CommissionWithholdingService.php` | Withholds configurable % of payout as atomic DEBIT into existing wallet ledger; releases after hold period as CREDIT; idempotent per payout; balance guard prevents overdraw. |
| Migration | None new | Reuses existing `vendor_wallets`, `wallet_transactions`, `vendor_payouts` tables. No new migration needed (holds/releases recorded in existing ledger). |
| Hook integration | `app/Services/ServiceBookingService.php` → `processVendorPayout()` | Calls `withholdForPayout()` only when enabled; pays `amount - withheld`. |

---

## 3. Controllers and API endpoints

None introduced. Withholding piggybacks on existing vendor payout processing (`ServiceBookingService::processVendorPayout`). No new HTTP endpoints or controllers.

---

## 4. Jobs, events and scheduled tasks

None introduced. Release (`releaseForPayout()`) is intended to be called by an existing/scheduled payout reconciliation process after hold period; no new scheduler job created (owner wires it per deployment).

---

## 5. Database migrations

**None new.** All writes go to existing tables:
- `wallet_transactions` (sources `COMMISSION_WITHHOLDING` DEBIT, `COMMISSION_WITHHOLDING_RELEASE` CREDIT — already in `WalletTransaction::SOURCES`)
- `vendor_wallets` (atomic increment/decrement)
- `vendor_payouts` (status already tracked)

No schema change required. No data rewritten.

---

## 6. Financial ledger interactions

- **Withhold:** Atomic DEBIT of configured % from vendor's primary wallet (`VendorWallet::decrement` with `balance >= $withheld` guard → throws if concurrent overdraw). Records `WalletTransaction` (`type='DEBIT'`, `source='COMMISSION_WITHHOLDING'`, `vendor_payout_id`).
- **Pay out:** Only `amount - withheld` debited to vendor; remainder stays held.
- **Release:** After `hold_period_days`, matching CREDIT posted back to wallet (`WalletTransaction`, `type='CREDIT'`, `source='COMMISSION_WITHHOLDING_RELEASE'`). Idempotent: one release credit per withheld payout.
- **Idempotency:** Payout id + source + type is the uniqueness check; replay never withholds/releases twice.
- **Guards:** Amount clamped to [0, payout amount, wallet balance]; never negative; never increases payout.
- **When disabled:** Both methods return `0.0` with zero side effects. Full amount paid exactly as legacy flow.

---

## 7. Authorization and tenant isolation

- Tenant-scoped: wallet lookup constrained by `tenant_id`.
- Atomic `lockForUpdate()` on wallet and payout rows prevents concurrent double-withhold.
- Cross-tenant payout withholding blocked by existing `VendorPayout` tenant scoping.
- `AuditLog` entries for `COMMISSION_WITHHOLDING_APPLIED` and `COMMISSION_WITHHOLDING_RELEASED` include tenant context.

---

## 8. Tests covering enabled and disabled states

**File:** `tests/Feature/CommissionWithholdingTest.php` (5 tests, included in 62-test regression batch)

| Test | State verified |
|------|----------------|
| Disabled state | `withholdForPayout`/`releaseForPayout` return `0.0`; no audit entries; full amount paid |
| Enabled state | PKR 50.0 withheld on PKR 100 payout at 50% rate; audit logged |
| Cap enforcement | Cap limits withheld amount |
| Minimum threshold | Payouts below threshold paid in full (no hold) |
| Release | Hold released after hold period; idempotent release (no double credit) |
| Concurrent balance guard | `ServiceBookingException` thrown if wallet balance changed concurrently |

**Result:** Part of `OK (62 tests, 370 assertions)` related-domain regression batch.  
**Pint:** PASSED on all withholding files.

---

## 9. Honest limitations

- Release timing relies on an external/scheduled call to `releaseForPayout()` after hold period; no auto-cron job created (owner wires per deployment — consistent with existing deployment-restricted items).
- Rate/amounts are config-driven; no default monetization.

---

## Verdict

**SAFE.** Commission withholding fully implemented, config-gated OFF by default in application config, `.env.example`, and `.env.production.example`. No payout behavior changes when disabled. All related tests pass. Pint clean.
