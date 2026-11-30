# PHASE 7 — Fixes

No document authorization rule was relaxed. No historical document re-rendered.

---

## 1. F26 — Invoice

`resources/views/documents/invoice.blade.php`

```blade
<title>{{ $booking->tenant->ntn_number ? "Tax Invoice" : "Invoice" }} - #{{ ... }}</title>

<div class="brand-subtitle">
    {{ $booking->tenant->address }}
    @if($booking->tenant->phone)
        &bull; Phone: {{ $booking->tenant->phone }}
    @endif
</div>
@if($booking->tenant->ntn_number)
    <div class="brand-subtitle">NTN / STRN: {{ $booking->tenant->ntn_number }}</div>
@endif
@if($booking->tenant->ntn_number)
    Official Tax Invoice
@else
    Invoice
@endif
```

Removed: `?? '4209182-7'`, `?? 'Main Boulevard, Lahore'`, "Provincial PRA/SRB Registered",
and the unconditional "Official Tax Invoice" in the title/print button.

---

## 2. F26 — Thermal receipt

```blade
<div class="brand">{{ $payment->tenant->name }}</div>
@if($payment->booking->hall->venue?->name)
    <div>Venue: {{ $payment->booking->hall->venue->name }}</div>
@endif
@if($payment->tenant->phone)
    <div>Ph: {{ $payment->tenant->phone }}</div>
@endif
```

Removed: `WEDDING_HALL`, `'Banquet & Convention Center'`, `'Grand Complex'`,
`'+92 300 1234567'`.

---

## 3. F26 — Agreement

```blade
<h1 class="brand-title">{{ $booking->tenant->name }}</h1>
<div class="brand-subtitle">
    @if($booking->hall->venue?->name)
        Venue: {{ $booking->hall->venue->name }}
    @endif
    @if($booking->tenant->phone)
        @if($booking->hall->venue?->name)
            |
        @endif
        Phone: {{ $booking->tenant->phone }}
    @endif
</div>
```

Removed: `WEDDING_HALL`, `'Wedding_Hall Banquet & Events Group'`, `'Main Banquet Complex'`,
`'+92 300 1234567'`.

---

## 4. F26 — Quotation

Address/phone printed only when present; `'Main Boulevard, Lahore'` fallback removed.

---

## 5. Files changed

| File | Change |
|---|---|
| `resources/views/documents/invoice.blade.php` | F26 |
| `resources/views/documents/thermal-receipt.blade.php` | F26 |
| `resources/views/documents/agreement.blade.php` | F26 |
| `resources/views/documents/quotation.blade.php` | F26 |
| `tests/Feature/DocumentLegalAccuracyPhase7Test.php` | NEW — 8 tests |

---

## 6. Deliberately NOT changed

- No authorization rule relaxed.
- No receipt-number retry loop added (P3-12 documented).
- No historical document regenerated.
- No migration / route change.
- No CI change.