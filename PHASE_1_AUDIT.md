# PHASE 1 — Security & Authentication

**Phase:** 1 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**HEAD (pre-phase):** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

---

## 1. Scope covered

Sanctum authentication, registration, login/logout, token revocation, password reset,
email verification, MFA (enrol / verify / recover / re-enrol), session fixation, rate
limiting, CSRF/XSS/SQLi/mass assignment, IDOR, API auth middleware, secrets/debug
exposure, file uploads, webhook replay.

---

## 2. Files reviewed

| File | Status |
|---|---|
| `app/Livewire/Auth/TwoFactorAuthComponent.php` | REVIEWED (full) |
| `app/Http/Middleware/TwoFactorAuth.php` | REVIEWED (full) |
| `app/Livewire/Auth/Login.php` | REVIEWED (full) |
| `app/Livewire/CustomerLogin.php` | REVIEWED (key paths) |
| `app/Livewire/PublicGuestRsvp.php` | REVIEWED (full) |
| `app/Http/Controllers/ApiTokenController.php` | REVIEWED (full) |
| `app/Http/Middleware/AuthenticateApiToken.php` | REVIEWED (full) |
| `app/Models/User.php` (2FA casts) | REVIEWED |
| `resources/views/livewire/auth/login.blade.php` | REVIEWED (full) |
| `resources/views/livewire/auth/customer-login.blade.php` | REVIEWED (full) |
| `resources/views/livewire/public-guest-rsvp.blade.php` | REVIEWED (full) |
| `bootstrap/app.php` (middleware + exception render) | REVIEWED |

---

## 3. Findings

### F10 — 2FA secret re-enrolment without re-authentication — **CONFIRMED, FIXED**
- **Location:** `app/Livewire/Auth/TwoFactorAuthComponent.php` `enableTwoFactor()`
- **Evidence:** the method persisted a brand-new `two_factor_secret` after verifying only
  a TOTP code. No password was required, so any session that reached the component could
  rotate the second factor.
- **Impact:** an attacker with a hijacked/stolen session could enrol their own authenticator
  and permanently lock out the real owner.
- **Fix:** when `two_factor_enabled` is already true, `password` is mandatory and verified
  with `Hash::check`. Enrolment attempts are rate-limited (5 per user+IP).

### F11 — 2FA session verification not bound to the user — **CONFIRMED, FIXED**
- **Location:** `TwoFactorAuthComponent` (`session()->put('2fa_verified', true)`) and
  `app/Http/Middleware/TwoFactorAuth.php`
- **Evidence:** the session key was a bare boolean, so a flag cleared for user A unlocked
  user B in the same browser session (account switch / session fixation).
- **Impact:** second factor could be skipped for a different account.
- **Fix:** the value stored is now the **user id**; the middleware requires
  `session('2fa_verified') === $user->id`. Disable clears the key.

### F12 — Recovery-code concurrent replay — **CONFIRMED, FIXED**
- **Location:** `TwoFactorAuthComponent::consumeRecoveryCode()`
- **Evidence:** read-check-write ran without a lock:
  `$codes = $user->two_factor_recovery_codes` … `$user->update([...])`.
  Two parallel requests could both pass `in_array()` and both consume the same code.
- **Impact:** a single recovery code could be redeemed more than once.
- **Fix:** consumption now runs inside `DB::transaction` with
  `User::whereKey($id)->lockForUpdate()`; the loser observes the code already removed.

### F13 — Public RSVP reveals private invitation data by phone — **CONFIRMED, FIXED**
- **Location:** `app/Livewire/PublicGuestRsvp.php`, `resources/views/livewire/public-guest-rsvp.blade.php`
- **Evidence:** `#[Locked] public ?GuestRsvp $foundRsvp` shipped the whole model to the
  browser, and the card rendered `booking->customer_name`, `guest_name`, `event_type`,
  `event_date`, `slot_type`, `hall->name` and `venue->address`.
- **Impact:** anyone knowing a phone number could read the host name, guest name, event
  date and venue address.
- **Fix:** only the RSVP **id** is kept client-side (`?string $foundRsvpId`); the model is
  resolved server-side from the session via a computed property (never serialised). The
  card now shows only a masked phone (`0300•••567`) plus a privacy note. The RSVP form
  still works and is re-verified against the entered phone on submit.

### F14 — Demo credentials on public login pages — **CONFIRMED, FIXED**
- **Location:** `resources/views/livewire/auth/login.blade.php:146-165`,
  `resources/views/livewire/auth/customer-login.blade.php:146-165`
- **Evidence:** "Demo Accounts" quick-fill buttons injected `admin@riwajgrand.pk` /
  `admin1235` (Super Admin), `owner@riwajgrand.pk` and `customer@example.com`.
- **Impact:** a public visitor was handed working Super Admin credentials.
- **Fix:** the whole block is wrapped in `@if(! app()->isProduction())`. Production
  renders no demo accounts at all.

---

## 4. Verified as already correct (no change needed)

| Control | Evidence |
|---|---|
| Login throttling | `Login.php:31-41` / `CustomerLogin.php:36-44` — 5/min per email+IP |
| Session fixation | `session()->regenerate()` on both login paths |
| Inactive-account rejection | status check + `Auth::logout()` |
| Password hashing | `'password' => 'hashed'` cast |
| 2FA secret at rest | `'two_factor_secret' => 'encrypted'` |
| Recovery codes at rest | stored as SHA-256 hashes, single use |
| Open-redirect guard | `normalizeIntended()` allow-list (relative paths only) |
| 2FA verify throttling | 5 attempts per user+IP |
| Disable-2FA re-auth | current password required |
| API tokens | `ApiTokenController` validates abilities against a fixed list |
| API auth | `AuthenticateApiToken` supports bearer + session, revokes on logout |
| Debug/secret exposure | no debug routes; `.env` gitignored |
| Mass assignment | models use explicit `$fillable` |

---

## 5. Phase 1 completion

| Criterion | Status |
|---|---|
| Authentication flows audited | DONE |
| MFA lifecycle secured | DONE (F10, F11, F12) |
| Session fixation / hijacking | DONE |
| Rate limiting / brute force | VERIFIED |
| IDOR / unauthorized access | VERIFIED (RSVP fixed) |
| Public credential disclosure | DONE (F14) |
| Regression tests added | DONE (12 tests) |
| Tests passing | DONE |

**Phase 1 status: COMPLETE** — 5/5 findings fixed, 12 regression tests green, 0 new P0/P1.