# PHASE 8 — Notifications & Integrations

**Phase:** 8 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

---

## 1. Scope covered

Email notifications, WhatsApp workflow, SMS consent/opt-in, tenant-aware templates,
webhook idempotency, retry/failure handling, duplicate prevention, queue behaviour,
delivery status, notification preferences, integration secrets.

---

## 2. Files reviewed

| File | Status |
|---|---|
| `app/Services/NotificationService.php` (249 lines) | REVIEWED (full) — **F23** |
| `app/Http/Controllers/WhatsAppWebhookController.php` | REVIEWED (full, F3 verified P5) |
| `app/Livewire/NotificationCenter.php` | REVIEWED (full) — consent UI |
| `resources/views/livewire/notification-center.blade.php` | REVIEWED + consent card |
| `app/Models/Notification.php` | REVIEWED |
| `app/Models/User.php` (notification prefs) | REVIEWED — consent cast |
| `database/migrations/2026_12_09_000001_add_notification_preferences_to_users_table.php` | REVIEWED — **default changed** |
| `app/Services/DispatchService.php` | REVIEWED (SMS dispatch path) |
| `tests/Feature/NotificationDeliveryTest.php` | REVIEWED + updated |
| `tests/Feature/NotificationConsentPhase8Test.php` | NEW |

---

## 3. Findings

### F23 — SMS sent without explicit consent — **CONFIRMED, FIXED**
- **Evidence:** `2026_12_09_000001` declared
  `sms_notifications_enabled->default(true)`, and `NotificationService::send()` gated SMS on
  that flag alone. There was **no consent record and no UI**, so every user with a phone
  number was enrolled in SMS by default.
- **Impact:** unsolicited text messages; a consent/privacy violation.
- **Fix:**
  1. Migration default changed to `default(false)` (opt-in for fresh installs).
  2. New migration `2026_12_24_000001_add_sms_consent_to_users_table.php` adds
     `sms_consent_at` (nullable).
  3. `NotificationService::send()` now requires
     `sms_notifications_enabled && sms_consent_at !== null && phone`.
  4. `NotificationCenter` gained `enableSmsNotifications()` (records consent) and
     `disableSmsNotifications()` (revokes), with a status card in the blade.
- **Verified:** no HTTP request is made without consent; with consent the gateway is called
  and `sms_sent_at` is recorded; consent can be granted and revoked from the UI.

### F3 — Webhook idempotency — **VERIFIED (Phase 5)**
- Claim-before-process + unique `(provider, message_id)` index.

---

## 4. Verified correct

| Control | Evidence |
|---|---|
| Email preference gate | `email_notifications_enabled` checked before send |
| Non-delivering mailer honesty | `log/array/null` never sets `email_sent_at` |
| SMS driver fail-closed | `log`/`null`/unconfigured/insecure HTTP → no send, no `sms_sent_at` |
| SMS throttle | 5 per user+type per 60s |
| Email throttle | 10 per user+type per 60s |
| Gateway rejection on HTTP 200 | body `status`/`success` honoured |
| Tenant scoping | cross-tenant assignment rejected |
| Delivery status | `email_sent_at` / `sms_sent_at` only on real success |
| Secrets | credentials via config/env, never logged |
| Duplicate prevention | notification rows are per-event; webhook dedupe index |

---

## 5. Phase 8 completion

| Criterion | Status |
|---|---|
| Email notifications | VERIFIED |
| WhatsApp workflow | VERIFIED |
| SMS consent + opt-in | **FIXED (F23)** |
| Tenant-aware templates | VERIFIED |
| Webhook idempotency | VERIFIED |
| Failed webhook retry | VERIFIED (no retry loop; fails closed) |
| Duplicate prevention | VERIFIED |
| Queue failure handling | VERIFIED (sync in local; driver-based) |
| Notification logs/delivery status | VERIFIED |
| User preferences | **FIXED** (consent UI added) |
| Secrets secure | VERIFIED |
| Regression tests | DONE (7 new + 10 updated) |

**Phase 8 status: COMPLETE** — F23 fixed end-to-end, 17 tests green.