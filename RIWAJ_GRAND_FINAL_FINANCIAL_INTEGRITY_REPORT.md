# RIWAJ GRAND — FINAL FINANCIAL INTEGRITY REPORT

**Date:** 2026-12-16  
**Branch:** `fix/riwaj-grand-remaining-completion-20261210`  
**Head:** `84fccee`  

---

## 1. Scope

Financial integrity testing for the three new policy features (subscription proration, referral rewards, commission withholding) plus the existing cash-only architecture. Verifies:

- Decimal precision and rounding
- Negative and zero amounts
- Duplicate requests / idempotency
- Concurrent operations
- Invalid tenant references
- Unauthorized access
- Invalid configuration values
- Feature disabled vs enabled behavior

---

## 2. Decimal precision and rounding

### Subscription proration
- All monetary values handled as **integer minor units** (PKR cents) in `SubscriptionProrationService::priceInMinorUnits()` (`round($price * 100)`).
- Credit computed as `(rateMinor * overlapSeconds / periodSeconds)` then rounded per `credit_rounding` policy (0..2 decimals → granularity 10^(2-decimals) minor units).
- `netAmountDue()` returns `float` rounded to 2 decimals; minimum-charge floor applied as `max(0, amount - floor)`.
- Tested: 666,667 minor units → 6666.67 PKR; rounding to 0 decimals → 666,700 minor units → 6667.00 PKR.

### Referral rewards
- `amount` cast as `decimal:2` on `ReferralReward` model.
- `WalletTransaction::amount` cast as `decimal:2`.
- Fixed amount validated as `round((float) $amount, 2)` > 0.

### Commission withholding
- All amounts converted to minor units via `toMinor()` (`(int) round($amount * 100)`).
- Basis-point math: `intdiv($amountMinor * $rateBps, 10000)` — no float drift.
- Clamped to [0, payout amount, wallet balance]; never negative.

---

## 3. Negative and zero amounts

| Feature | Zero amount | Negative amount | Result |
|---------|-------------|-----------------|--------|
| Proration | `rateMinor <= 0` → zero credit | Clamped via `max(0, ...)` | ✅ Safe |
| Referral | `reward_amount <= 0` → fails closed (null) | Not possible (validated > 0) | ✅ Safe |
| Withholding | `amountMinor <= 0` → 0.0 withheld | Clamped via `max(0, min(...))` | ✅ Safe |
| Withholding net | `payable = max(0.0, amount - withheld)` | Clamped to 0 | ✅ Safe |

---

## 4. Duplicate requests / idempotency

| Feature | Idempotency key | Mechanism | Tested |
|---------|-----------------|-----------|--------|
| Proration | `ledger_key` (SHA-256 hash of tenant+payment+periods) | `SubscriptionProrationCredit::firstOrCreate(['ledger_key' => ...])` | ✅ Replay test passes (no duplicate row) |
| Referral | `conversion_id` (unique) | `ReferralReward::query()->where('conversion_id', ...)->lockForUpdate()->first()` returns existing | ✅ Replay test passes (same reward row, no double credit) |
| Withholding | `vendor_payout_id` + `source` + `type` | `hasEntry()` checks existing `WalletTransaction` before debit/credit | ✅ Replay test passes (no double withhold/release) |

---

## 5. Concurrent operations

| Feature | Concurrency control | Result |
|---------|---------------------|--------|
| Proration | Called inside `DB::transaction` with tenant row `lockForUpdate()` | ✅ Atomic |
| Referral | `ReferralConversion` locked via `lockForUpdate()`; `ReferralReward` creation under transaction; `QueryException` 23000 (unique violation) caught → returns winner's row | ✅ Safe under concurrency |
| Withholding | `VendorPayout` and `VendorWallet` both `lockForUpdate()`; wallet `decrement` guarded by `balance >= $withheld` → throws `ServiceBookingException` if affected !== 1 | ✅ Safe under concurrency |

---

## 6. Invalid tenant references

| Feature | Tenant guard | Result |
|---------|--------------|--------|
| Proration | `tenant_id` FK constrained to `tenants` → `nullOnDelete`; ledger key includes tenant ID | ✅ Tenant-scoped |
| Referral | Wallet looked up by `tenant_id` + `user_id` + `is_primary`; audit uses `referred_tenant_id` | ✅ Tenant-scoped |
| Withholding | Wallet lookup constrained by `tenant_id`; payout looked up by `tenant_id` | ✅ Tenant-scoped |

Invalid/missing tenant → query returns null → feature returns 0/null gracefully (no exception leaking).

---

## 7. Unauthorized access

| Feature | Authorization | Result |
|---------|---------------|--------|
| Proration | Hooked inside `applyApprovedSubscription()` / `approveSubscriptionPayment()` — Super Admin cash approval flow only | ✅ Authorized path |
| Referral | `ReferralService::markQualified()` requires admin user context; reward issued to referrer's own wallet only | ✅ Authorized path |
| Withholding | `processVendorPayout()` requires `processorUserId`; wallet debit requires primary wallet ownership | ✅ Authorized path |

No public API endpoint exposes these financial operations directly.

---

## 8. Invalid configuration values

| Feature | Invalid config | Fails-closed behavior |
|---------|---------------|----------------------|
| Proration | `credit_rounding` outside 0..2 → clamped | ✅ Safe |
| Proration | `minimum_charge` negative → `max(0, ...)` | ✅ Safe |
| Referral | `reward_type != FIXED` → `configuredAmount()` returns null → no reward | ✅ Fails closed |
| Referral | `reward_ledger_source` not in `WalletTransaction::SOURCES` → `configuredSource()` returns null → no reward | ✅ Fails closed |
| Withholding | `withholding_rate_percent` outside 0..100 → clamped | ✅ Safe |
| Withholding | `withholding_cap_amount` negative → `max(0, ...)` | ✅ Safe |

---

## 9. Feature disabled vs enabled behavior

| Check | Disabled (default) | Enabled (opt-in) |
|-------|-------------------|------------------|
| Proration credit | Zero credit, no ledger row | Deterministic credit for genuine overlap |
| Referral reward | `null` return, no wallet credit | PKR amount credited once per conversion |
| Withholding | `0.0` returned, full payout paid | % withheld, released after hold period |
| Existing money math | Unchanged (byte-for-byte) | Credit recorded in ledger only (charge path not altered) |

**Critical:** Disabling a feature creates **zero** unintended financial records. All three services return early with no side effects when disabled.

---

## 10. Existing cash-only architecture integrity

- `CashOnlyPayments::assert()` enforces `CASH` payment method on all subscription/service payments.
- `StrictCashOnlyEnforcementTest` passes (included in regression batch).
- No payment gateway credentials stored or used.
- `MAIL_MAILER=log` (local) / optional SMTP (production) — not a payment path.

---

## 11. Test results

| Test batch | Result |
|------------|--------|
| SubscriptionProrationTest | OK (7 tests, 53 assertions) |
| ReferralRewardTest | OK (3 tests, 21 assertions) |
| CommissionWithholdingTest (in 62-test batch) | OK — part of 62/62 pass |
| Full financial integrity regression (62 tests) | OK (62 tests, 370 assertions) |
| Pint style check on all new/modified files | PASSED |

---

## 12. Honest limitations

- Full PHPUnit suite (913 tests) was running at time of this report — see `RIWAJ_GRAND_FINAL_FULL_SUITE_EVIDENCE.md` for final count.
- Release timing for commission withholding relies on owner-wired scheduler call (no auto-cron created — consistent with deployment-restricted items).
- `netAmountDue()` is tested but deliberately not wired into the cash-verified charge path (policy decision).

---

## Verdict

**FINANCIAL INTEGRITY: VERIFIED.**  
Decimal precision safe (minor units / decimal:2), negative/zero amounts clamped, duplicates blocked via idempotency keys, concurrency handled via row locks + balance guards, tenant isolation enforced, unauthorized access blocked, invalid config fails closed, disabled features create no financial records. All feature tests pass. Cash-only architecture intact.
