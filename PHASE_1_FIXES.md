# PHASE 1 — Fixes

**Scope:** authentication, MFA, session, public RSVP, demo-credential disclosure.
**Production behaviour preserved:** cash-only ledger untouched, tenant isolation untouched,
no new dependency, no payment gateway, no CI change.

---

## 1. F10 — Re-enrolment requires the current password

`app/Livewire/Auth/TwoFactorAuthComponent.php`

```php
$enrolKey = '2fa-enable:'.$user->id.'|'.request()->ip();

if (RateLimiter::tooManyAttempts($enrolKey, 5)) { ... }

if ($user->two_factor_enabled) {
    $this->validate(['password' => ['required', 'string']]);

    if (! Hash::check($this->password, $user->password)) {
        RateLimiter::hit($enrolKey, 300);
        $this->errorMessage = 'Your password is incorrect.';
        return;
    }
}
```

Also clears `$this->password` after success and on disable.

---

## 2. F11 — Session flag bound to the user id

`TwoFactorAuthComponent` (3 call sites) now stores the id:

```php
session()->put('2fa_verified', $user->id);
```

`app/Http/Middleware/TwoFactorAuth.php`

```php
if ($request->session()->get('2fa_verified') === $user->id) {
    return $next($request);
}
```

`disableTwoFactor()` now calls `session()->forget('2fa_verified')`.

---

## 3. F12 — Atomic, single-use recovery codes

```php
private function consumeRecoveryCode(User $user, string $plain): bool
{
    $hash = hash('sha256', $plain);

    return DB::transaction(function () use ($user, $hash): bool {
        $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $codes = $locked->two_factor_recovery_codes ?: [];

        if (! in_array($hash, $codes, true)) {
            return false;
        }

        $remaining = array_values(array_filter($codes, fn ($c) => ! hash_equals($c, $hash)));
        $locked->update(['two_factor_recovery_codes' => $remaining]);

        return true;
    });
}
```

---

## 4. F13 — RSVP no longer ships private data

`app/Livewire/PublicGuestRsvp.php`

```php
#[Locked]
public ?string $foundRsvpId = null;      // was: ?GuestRsvp $foundRsvp

public function getFoundRsvpProperty(): ?GuestRsvp   // computed, never serialised
{
    $id = $this->foundRsvpId;
    if (! $id || (string) session('rsvp.found_id') !== (string) $id) {
        return null;
    }
    return GuestRsvp::with('booking.hall.venue')->find($id);
}

public function getMaskedPhoneProperty(): string     // 0300•••567
```

`searchInvitation()` stores `session(['rsvp.found_id' => $invitation->id])` and sets only
the id. `submitRsvp()` re-resolves from the phone and compares ids before writing.

Blade now renders a masked phone + privacy note instead of host/guest/event/venue.

---

## 5. F14 — Demo credentials gated to non-production

Both `login.blade.php` and `auth/customer-login.blade.php`:

```blade
@if(! app()->isProduction())
  ... demo quick-fill ...
@endif
```

---

## 6. Files changed

| File | Change |
|---|---|
| `app/Livewire/Auth/TwoFactorAuthComponent.php` | F10, F11, F12 |
| `app/Http/Middleware/TwoFactorAuth.php` | F11 |
| `app/Livewire/PublicGuestRsvp.php` | F13 |
| `resources/views/livewire/public-guest-rsvp.blade.php` | F13 |
| `resources/views/livewire/auth/login.blade.php` | F14 |
| `resources/views/livewire/auth/customer-login.blade.php` | F14 |
| `tests/Feature/AuthenticationHardeningPhase1Test.php` | NEW — 12 tests |

(Phase 0 formatting-only edits to `VenueChatWidget.php` and 5 test files remain
uncommitted from the previous phase.)

---

## 7. Deliberately NOT changed

- Sanctum guard, token abilities, API contract.
- Login/CustomerLogin throttling and session regeneration (already correct).
- Cash-only financial rules.
- Any CI workflow.
- No new dependency added.