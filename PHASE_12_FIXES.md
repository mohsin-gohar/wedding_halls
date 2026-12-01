# PHASE 12 — Fixes

---

## 1. P1-06 — Email verification now persists

`app/Livewire/Auth/VerifyEmail.php`

```php
// before — silently discarded because email_verified_at is not fillable
$user->update(['email_verified_at' => now()]);

// after — trusted server-side write (signed link + HMAC token already verified)
$user->forceFill(['email_verified_at' => now()])->save();
```

`email_verified_at` is intentionally **not** added to `$fillable`: a user must never
self-certify their address. Only this controller may set it, and only after
`hasValidSignature()` plus a matching `hash_hmac('sha256', email|id, app.key)`.

---

## 2. P2-07 — Mojibake removed from Blade templates

Replaced double-encoded punctuation with the intended characters:

| Mojibake | Correct |
|---|---|
| `â€”` | `—` |
| `â€¢` | `•` |
| `â€¦` | `…` |
| malformed emoji runs | removed |

Files touched: `documents/invoice`, `documents/quotation`, `documents/agreement`,
`documents/thermal-receipt`, `livewire/notification-center`,
`livewire/public-chat-widget`, `livewire/public-services`, `welcome`.

Verified: 0 mojibake sequences remain in `resources/views`, `app`, `database`, `config`.

---

## 3. P3-22 — 2FA session assertion

`tests/Feature/TwoFactorChallengeHttpTest.php`

```php
$this->assertSame($user->id, session('2fa_verified'));   // was assertTrue(...)
```

---

## 4. P1-01 — TenantBrandTest

`tests/Unit/TenantBrandTest.php` now extends `Tests\TestCase` with `RefreshDatabase`,
and sets `logo` / `cover_image` as real columns.

---

## 5. Files changed

| File | Change |
|---|---|
| `app/Livewire/Auth/VerifyEmail.php` | **P1-06** |
| `resources/views/documents/*.blade.php` (4) | P2-07 |
| `resources/views/livewire/*.blade.php` (3) | P2-07 |
| `resources/views/welcome.blade.php` | P2-07 |
| `tests/Unit/TenantBrandTest.php` | P1-01 |
| `tests/Feature/TwoFactorChallengeHttpTest.php` | P3-22 |

No route, migration, policy or authorization rule was changed.