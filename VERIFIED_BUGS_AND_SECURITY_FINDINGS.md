# VERIFIED BUGS & SECURITY FINDINGS

Only findings with code evidence are listed. Severity: P0 blocker · P1 high · P2 medium · P3 low.

## Fixed in Phases 0–15 (verified present in code)

| ID | Sev | Finding | Evidence |
|---|---|---|---|
| F10 | P1 | 2FA re-enrolment without password | `TwoFactorAuthComponent::enableTwoFactor()` now requires password |
| F11 | P1 | 2FA session flag not user-bound | `session('2fa_verified') === $user->id` |
| F12 | P1 | Recovery-code replay | `DB::transaction` + `lockForUpdate` |
| F13 | P1 | RSVP leaks invitation data by phone | session-backed id only; masked phone |
| F14 | P1 | Demo Super Admin credentials public | `@if(! app()->isProduction())` |
| F2 | P1 | Enterprise role permission drift | all 4 pairs 0-diff |
| F8 | P1 | Booking-manager helper | `isRoleFamily()` |
| F25 | P1 | Per-process booking lock | fail-closed `reservationLock()` |
| P1-04 | P1 | Monthly/weekly summaries always 0 | `$now->copy()->startOfMonth()` |
| F26 | P1 | Fabricated NTN/phone/venue | conditional rendering |
| F23 | P1 | SMS without consent | `sms_consent_at` + gate |
| P1-06 | P1 | Email verification never persisted | `forceFill()->save()` |
| P1-07 | P1 | deploy.sh swallowed symlink failure | `\|\| true` removed |
| P1-08 | P1 | hostinger:setup false success | exit-code check |
| P1-13 | P1 | owner/manager lacked `reports.export` | added |

### Open

| ID | Sev | Finding | Evidence |
|---|---|---|---|
| P1-01 | P1 | `TenantBrandTest` needs booted app | Unit 1 error |
| P2-01 | P2 | Full suite deadlocks on MariaDB ~52% | batched workaround |
| P3-10 | P3 | Dead `PhotographerPackage` model | 0 references |
| P3-11 | P3 | Legacy `VenueShift` | 1 reference |
| P3-24 | P3 | ClamAV absent | 0 references |

### Not yet audited (475 files)

Security of the unread files is **not verified**. No claim is made about them.