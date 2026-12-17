# RIWAJ GRAND — REFERRAL REWARDS AUDIT

**Date:** 2026-12-16  
**Branch:** `fix/riwaj-grand-remaining-completion-20261210`  
**Head:** `84fccee`  
**Policy status:** DISABLED BY DEFAULT (opt-in)

---

## 1. Configuration

| Key | Default | Env var | Source |
|-----|---------|---------|--------|
| `referral.rewards_enabled` | `false` | `REFERRAL_REWARDS_ENABLED` | `config/referral.php` |
| `referral.reward_type` | `FIXED` | `REFERRAL_REWARD_TYPE` | `config/referral.php` |
| `referral.reward_amount` | `0` | `REFERRAL_REWARD_AMOUNT` | `config/referral.php` |
| `referral.reward_eligibility` | `QUALIFIED` | `REFERRAL_REWARD_ELIGIBILITY` | `config/referral.php` |
| `referral.reward_cap_per_customer` | `1` | `REFERRAL_REWARD_CAP_PER_CUSTOMER` | `config/referral.php` |
| `referral.reward_expiry_days` | `365` | `REFERRAL_REWARD_EXPIRY_DAYS` | `config/referral.php` |
| `referral.reward_ledger_source` | `REFERRAL_REWARD` | `REFERRAL_REWARD_LEDGER_SOURCE` | `config/referral.php` |

**OFF-by-default verification:**
- `config/referral.php`: `'rewards_enabled' => env('REFERRAL_REWARDS_ENABLED', false)` — master kill switch.
- `.env.example`: `REFERRAL_REWARDS_ENABLED=false`
- `.env.production.example`: `REFERRAL_REWARDS_ENABLED=false`
- `referral_amount` defaults to `0` → even if switch flipped, pays nothing until positive amount configured.
- `configuredSource()` fails closed unless source is in `WalletTransaction::SOURCES`.
- All three locations confirm default disabled / zero amount.

---

## 2. Service & model implementation

| Component | Path | Purpose |
|-----------|------|---------|
| Service | `app/Services/ReferralRewardService.php` | Issues idempotent fixed reward to referrer's primary vendor wallet; gated behind enabled + positive amount; self-referral blocked; cap enforced. |
| Model | `app/Models/ReferralReward.php` | Durable idempotent record; links conversion → wallet transaction; no balance of its own. |
| Migration | `database/migrations/2026_12_28_000001_create_referral_rewards_table.php` | Additive, idempotent (`hasTable` guard), reversible `down()`. |
| Hook integration | `app/Services/ReferralService.php` → `markQualified()` | Calls `issueForConversion()` only when `rewards_enabled` is true. |

---

## 3. Controllers and API endpoints

None introduced. Reward issuance piggybacks on existing admin qualification of referral conversion (`ReferralService::markQualified()`). No new HTTP endpoints or controllers.

---

## 4. Jobs, events and scheduled tasks

None introduced. No scheduler job, no event, no queue job.

---

## 5. Database migrations

**`2026_12_28_000001_create_referral_rewards_table.php`**

| Attribute | Detail |
|-----------|--------|
| Idempotent | Yes — `if (Schema::hasTable(...)) return;` |
| Reversible | Yes — `down()` drops only the new table |
| Rewrites existing data | No |
| New table | `referral_rewards` |
| Idempotency key | `conversion_id` (unique) prevents double payout per conversion |

---

## 6. Financial ledger interactions

- Credits the referrer's existing primary vendor wallet (`VendorWallet`) via atomic `increment('balance', $amount)`.
- Writes matching `WalletTransaction` row (`type='CREDIT'`, `source='REFERRAL_REWARD'`).
- Creates `ReferralReward` row linking conversion, referrer, referred, wallet, and transaction.
- Idempotent: replay returns canonical existing row, never pays twice.
- Self-referral blocked (identity hash + email + phone comparison).
- Cap per referrer enforced (`reward_cap_per_customer`, default 1).
- **When disabled:** `issueForConversion()` returns `null` immediately — no wallet credit, no ledger row, no reward record, no audit entries.
- Fails closed if `reward_type != FIXED`, `reward_amount <= 0`, or `reward_ledger_source` not in `WalletTransaction::SOURCES`.
- Amounts handled as decimal:2 to avoid float drift.
- `ReferralConversion::STATUS_QUALIFIED` required; active referral required; expiry window enforced.

---

## 7. Authorization and tenant isolation

- Tenant-scoped: reward written to wallet of referrer's tenant.
- `referred_tenant_id` carried through for audit.
- Cross-tenant referral reward issuance is blocked by existing attribution logic.
- Admin qualification gate (`ReferralService::markQualified`) requires admin user context.

---

## 8. Tests covering enabled and disabled states

**File:** `tests/Feature/ReferralRewardTest.php` (3 tests, 21 assertions)

| Test | State verified |
|------|----------------|
| `test_rewards_are_inert_by_default` | Disabled → null return, no reward row, no wallet txn, no audit entries |
| `test_qualified_conversion_is_rewarded_once_with_idempotent_replay` | Enabled → PKR 500 credited exactly once; wallet balance updated; audit logged; replay idempotent (same reward row) |
| `test_reward_is_blocked_for_self_referral_and_cap_reached` | Self-referral blocked → null; second conversion for same referrer blocked → null; count stays 1 |

**Result:** `OK (3 tests, 21 assertions)` on SQLite in-memory.  
**Pint:** PASSED on all referral files.

---

## 9. Honest limitations

- Reward trigger is admin qualification of conversion; no automatic reward on registration.
- Only `FIXED` reward type implemented; `PERCENT` or other types fail closed.
- Money flows through existing vendor wallet ledger — no parallel money store invented.

---

## Verdict

**SAFE.** Referral rewards fully implemented, config-gated OFF by default in application config, `.env.example`, and `.env.production.example`. No money moves when disabled. All 3 tests pass. Pint clean.
