# RIWAJ GRAND — SUBSCRIPTION PRORATION AUDIT

**Date:** 2026-12-16  
**Branch:** `fix/riwaj-grand-remaining-completion-20261210`  
**Head:** `84fccee`  
**Policy status:** DISABLED BY DEFAULT (opt-in)

---

## 1. Configuration

| Key | Default | Env var | Source |
|-----|---------|---------|--------|
| `subscription.proration.enabled` | `false` | `SUBSCRIPTION_PRORATION_ENABLED` | `config/subscription.php` |
| `subscription.proration.credit_rounding` | `2` | `SUBSCRIPTION_PRORATION_CREDIT_ROUNDING` | `config/subscription.php` |
| `subscription.proration.minimum_charge` | `0` | `SUBSCRIPTION_PRORATION_MINIMUM_CHARGE` | `config/subscription.php` |

**OFF-by-default verification:**
- `config/subscription.php` line: `'enabled' => env('SUBSCRIPTION_PRORATION_ENABLED', false)`
- `.env.example`: `SUBSCRIPTION_PRORATION_ENABLED=false`
- `.env.production.example`: `SUBSCRIPTION_PRORATION_ENABLED=false`
- All three locations confirm default `false`.

---

## 2. Service & model implementation

| Component | Path | Purpose |
|-----------|------|---------|
| Service | `app/Services/SubscriptionProrationService.php` | Computes credit for mid-cycle plan changes; idempotent ledger persistence; `netAmountDue()` floor enforcement. |
| Model | `app/Models/SubscriptionProrationCredit.php` | Immutable ledger row (UUID, casts, relations to tenant/payment/plan). |
| Migration | `database/migrations/2026_12_16_000001_create_subscription_proration_credits.php` | Additive, `hasTable`-guarded, reversible `down()`. No data rewrite. |

**Hook integration (gated behind `isEnabled()`):**
- `app/Services/SubscriptionService.php` → `applyApprovedSubscription()` calls `creditForChange()` only when enabled.
- `app/Livewire/AdminDashboard.php` → `approveSubscriptionPayment()` calls `creditForChange()` only when enabled.

---

## 3. Controllers and API endpoints

None. Proration is a service-layer hook inside existing subscription payment approval flow — no new HTTP endpoints, no new controllers.

---

## 4. Jobs, events and scheduled tasks

None introduced. The feature piggybacks on the existing subscription payment approval path (already triggered manually by Super Admin via AdminDashboard). No scheduler job, no event listener, no queue job.

---

## 5. Database migrations

**`2026_12_16_000001_create_subscription_proration_credits.php`**

| Attribute | Detail |
|-----------|--------|
| Idempotent | Yes — `if (Schema::hasTable(...)) return;` |
| Reversible | Yes — `down()` drops only the opt-in table |
| Rewrites existing data | No |
| New table | `subscription_proration_credits` |
| Idempotency key | `ledger_key` (unique SHA-256 hash) prevents duplicate credits |

---

## 6. Financial ledger interactions

- Writes to `subscription_proration_credits` table only when enabled AND overlap exists AND credit > 0.
- `netAmountDue()` applies credit + minimum-charge floor; capped so net never falls below floor and never increases the charge.
- **When disabled:** `creditForChange()` returns zero credit, writes no ledger row, `netAmountDue()` returns untouched amount. Byte-for-byte unchanged existing behavior.
- Amounts handled as integer minor units (PKR cents) to avoid float drift.
- Never negative; zero-priced plans yield no credit; deferred activation (legacy flow) yields `no_overlap` → zero credit.

---

## 7. Authorization and tenant isolation

- Multi-tenant scoped: `tenant_id` foreign key constrained to `tenants` table.
- Ledger key includes tenant ID so credits are tenant-scoped.
- Called inside existing `DB::transaction` with tenant row locked (`lockForUpdate()`).
- No cross-tenant access introduced.

---

## 8. Tests covering enabled and disabled states

**File:** `tests/Feature/SubscriptionProrationTest.php` (7 tests, 53 assertions)

| Test | State verified |
|------|----------------|
| `test_disabled_by_default_computes_no_credit_and_writes_no_ledger_row` | Disabled → zero credit, no DB write |
| `test_disabled_by_default_preserves_existing_plan_change_money_behavior` | Disabled → exact new-plan price charged, no expiry change |
| `test_enabled_computes_deterministic_credit_for_a_mid_cycle_change_and_is_idempotent` | Enabled → deterministic 666,667 minor units; replay idempotent |
| `test_credit_is_never_negative_for_deferred_or_invalid_periods` | Enabled → deferred/no-overlap → zero credit; reversed boundaries → zero; zero-price plan → zero |
| `test_credit_rounding_policy_is_applied_in_minor_units` | Enabled → rounding decimals honored |
| `test_net_amount_due_respects_disabled_switch_and_minimum_charge_floor` | Disabled → amount untouched; Enabled → credit applied; floor caps credit; floor above charge never increases |

**Result:** `OK (7 tests, 53 assertions)` on SQLite in-memory.  
**Pint:** PASSED on all proration files.

---

## 9. Honest limitations

- The existing cash-approval flow activates the new plan at the **old period end** (no overlap), so even when enabled it correctly produces **zero credit** — enabling the flag alone never invents money.
- `netAmountDue()` is tested but deliberately **not** wired into the cash-verified charge path: reducing what finance collects is a policy decision never specified. The computed credit is recorded in the ledger and available for a later explicitly-configured application step.
- Migration is additive/reversible; `down()` drops only the opt-in ledger table.

---

## Verdict

**SAFE.** Proration is fully implemented, config-gated OFF by default in application config, `.env.example`, and `.env.production.example`. No existing money math changes when disabled. All 7 tests pass. Pint clean.
