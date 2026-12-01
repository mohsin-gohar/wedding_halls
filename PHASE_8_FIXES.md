# PHASE 8 — Fixes

No notification channel was removed. SMS is now opt-in and revocable.

---

## 1. F23 — SMS consent default (opt-in)

`database/migrations/2026_12_09_000001_add_notification_preferences_to_users_table.php`

```php
// before
$table->boolean('sms_notifications_enabled')->default(true)->after('email_notifications_enabled');

// after
$table->boolean('sms_notifications_enabled')->default(false)->after('email_notifications_enabled');
```

---

## 2. F23 — Explicit consent record

**New** `database/migrations/2026_12_24_000001_add_sms_consent_to_users_table.php`

```php
$table->timestamp('sms_consent_at')->nullable()->after('sms_notifications_enabled');
```

`app/Models/User.php`: `sms_consent_at` added to `$fillable` and cast to `datetime`.

---

## 3. F23 — Delivery gate

`app/Services/NotificationService.php`

```php
// SMS is opt-in: the flag alone is not consent (F23).
if ($user && $user->sms_notifications_enabled
    && $user->sms_consent_at !== null
    && $user->phone) {
    $this->sendSmsNotification($notification, $user);
}
```

---

## 4. F23 — Consent UI

`app/Livewire/NotificationCenter.php`

```php
public function enableSmsNotifications(): void   // records sms_consent_at = now()
public function disableSmsNotifications(): void  // clears flag + consent
```

`resources/views/livewire/notification-center.blade.php`: status card with
Enable/Disable SMS and the current consent state.

---

## 5. Test updates (no assertion weakened)

`tests/Feature/NotificationDeliveryTest.php`

- `test_notification_preferences_default_to_enabled` → renamed
  `..._default_to_opt_in`, now asserts SMS **off** and consent **null**.
- `makeUser()` now sets `sms_consent_at` so delivery tests exercise the consented path.

---

## 6. Files changed

| File | Change |
|---|---|
| `database/migrations/2026_12_09_000001_...php` | SMS default → false |
| `database/migrations/2026_12_24_000001_add_sms_consent_to_users_table.php` | NEW |
| `app/Models/User.php` | consent fillable + cast |
| `app/Services/NotificationService.php` | consent gate |
| `app/Livewire/NotificationCenter.php` | consent actions + state |
| `resources/views/livewire/notification-center.blade.php` | consent card |
| `tests/Feature/NotificationDeliveryTest.php` | updated for opt-in |
| `tests/Feature/NotificationConsentPhase8Test.php` | NEW — 7 tests |

---

## 7. Deliberately NOT changed

- No channel removed; email behaviour unchanged.
- No gateway credentials altered.
- No CI change.
- Existing users are not mass-modified: SMS simply stays off until they opt in.