# PHASE 5 — Fixes

Cash-only policy preserved. No gateway, no new money source, no historical row rewritten.

---

## 1. P1-04 — Mutable Carbon range in payment summaries

`app/Services/PaymentService.php`

```php
// before — both bounds are the SAME mutated instance
$query->whereBetween('created_at', [$now->startOfMonth(), $now->endOfMonth()]);

// after
$query->whereBetween('created_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()]);
$query->whereBetween('created_at', [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()]);
```

---

## 2. F16 — Accurate launch copy

`resources/views/livewire/public-services.blade.php`

```blade
Zero Listing Fee &bull; No Setup Cost &bull; Instant Marketplace Launch
```

(replaces `Zero Rent • Zero Commission • Instant Marketplace Launch`)

---

## 3. Files changed

| File | Change |
|---|---|
| `app/Services/PaymentService.php` | P1-04 |
| `resources/views/livewire/public-services.blade.php` | F16 |
| `tests/Feature/FinanceIntegrityPhase5Test.php` | NEW — 8 tests |

---

## 4. Deliberately NOT changed

- No payment gateway / card / bank transfer added.
- No commission rate changed (per-tenant `commission_rate` is a business decision).
- No historical payment or refund modified.
- No migration change.
- No CI change.