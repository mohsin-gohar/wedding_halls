# PHASE 3 — Fixes

No existing table was dropped, no historical row rewritten, no production data touched.
All changes are additive or protective.

---

## 1. F1 — Utility backfill date parsing

`database/migrations/2026_12_22_000003_backfill_utility_expense_links.php`

```php
// before (crashes on populated DBs)
'expense_date' => optional($log->created_at)->format('Y-m-d') ?? now()->toDateString(),

// after
'expense_date' => $this->resolveExpenseDate($log->created_at ?? null),
```

```php
private function resolveExpenseDate(mixed $createdAt): string
{
    if (is_string($createdAt) && $createdAt !== '') {
        try {
            return \Illuminate\Support\Carbon::parse($createdAt)->toDateString();
        } catch (\Throwable) {
            return now()->toDateString();
        }
    }

    return now()->toDateString();
}
```

---

## 2. F7 — Collision-safe booking references

`app/Models/Booking.php`

```php
public static function generateReference(): string
{
    do {
        $reference = 'BK-'.strtoupper(now()->format('Ym')).'-'
            .strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    } while (static::query()->where('booking_reference', $reference)->exists());

    return $reference;
}
```

---

## 3. F20 — FK hardening creates missing constraints

`database/migrations/2026_12_23_000001_harden_financial_foreign_keys_and_unique_indexes.php`

```php
if ($this->foreignKeyExists($table, $constraint)) {
    // drop + recreate with restrictOnDelete
    return;
}

// No existing constraint: create it (was: silently return)
Schema::table($table, function (Blueprint $blueprint) use ($column, $referenceTable): void {
    $blueprint->foreign($column)->references('id')->on($referenceTable)->restrictOnDelete();
});
```

`foreignKeyExists()` now logs (`Log::warning`) instead of failing silently.

---

## 4. F22 — Analytics seeder production guard

`database/seeders/AnalyticsDataSeeder.php`

```php
if (app()->environment('production')) {
    throw new \RuntimeException('AnalyticsDataSeeder is for local/staging QA only and is disabled in production.');
}
```

---

## 5. Files changed

| File | Change |
|---|---|
| `database/migrations/2026_12_22_000003_backfill_utility_expense_links.php` | F1 |
| `app/Models/Booking.php` | F7 |
| `database/migrations/2026_12_23_000001_harden_financial_foreign_keys_and_unique_indexes.php` | F20 |
| `database/seeders/AnalyticsDataSeeder.php` | F22 |
| `tests/Feature/DatabaseIntegrityPhase3Test.php` | NEW — 7 tests |

---

## 6. Deliberately NOT changed

- No migration made reversible that was intentionally irreversible (financial history).
- No historical row updated or deleted.
- No index dropped.
- No seeder made to run in production.
- No CI change.